<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Dbal;

use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Account\Domain\Tokens;
use App\Account\Infrastructure\TokenCipher;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * Plain SQL instead of the ORM, so the tokens are sealed here, explicitly, not by a Doctrine type or a lifecycle hook
 * (AGENTS.md): TokenCipher on the way in, and on the way out. Saving is an upsert, so saving an account twice changes
 * nothing.
 */
final readonly class DbalSourceAccountRepository implements SourceAccountRepository
{
    private const string SELECT = <<<'SQL'
        SELECT a.user_id, a.source, a.external_id, u.display_name, a.access_token, a.refresh_token, a.access_token_expires_at
        FROM source_account a JOIN app_user u ON u.id = a.user_id
        SQL;

    public function __construct(private Connection $connection, private TokenCipher $cipher)
    {
    }

    public function nextUserId(): UserId
    {
        return UserId::fromString(Uuid::v7()->toRfc4122());
    }

    public function byExternalId(string $source, string $externalId): ?SourceAccount
    {
        return $this->one(self::SELECT.' WHERE a.source = :source AND a.external_id = :external', ['source' => $source, 'external' => $externalId]);
    }

    public function forUser(UserId $user, string $source): ?SourceAccount
    {
        return $this->one(self::SELECT.' WHERE a.user_id = :user AND a.source = :source', ['user' => $user->toString(), 'source' => $source]);
    }

    public function lockedFor(UserId $user, string $source): ?SourceAccount
    {
        return $this->one(self::SELECT.' WHERE a.user_id = :user AND a.source = :source FOR UPDATE OF a', ['user' => $user->toString(), 'source' => $source]);
    }

    public function save(SourceAccount $account): void
    {
        $tokens = $account->tokens();
        $this->connection->transactional(function (Connection $connection) use ($account, $tokens): void {
            $connection->executeStatement(<<<'SQL'
                INSERT INTO app_user (id, display_name) VALUES (:id, :name)
                ON CONFLICT (id) DO UPDATE SET display_name = EXCLUDED.display_name
                SQL, ['id' => $account->user()->toString(), 'name' => $account->displayName()]);
            $connection->executeStatement(<<<'SQL'
                INSERT INTO source_account (user_id, source, external_id, access_token, refresh_token, access_token_expires_at)
                VALUES (:user, :source, :external, :access, :refresh, :expires)
                ON CONFLICT (user_id, source) DO UPDATE SET access_token = EXCLUDED.access_token,
                    refresh_token = EXCLUDED.refresh_token, access_token_expires_at = EXCLUDED.access_token_expires_at
                SQL, [
                'user' => $account->user()->toString(),
                'source' => $account->source(),
                'external' => $account->externalId(),
                'access' => $this->cipher->encrypt($tokens->access->value),
                'refresh' => $this->cipher->encrypt($tokens->refresh->value),
                'expires' => $tokens->expiresAt->format(\DateTimeInterface::ATOM),
            ], ['access' => ParameterType::BINARY, 'refresh' => ParameterType::BINARY]);
        });
    }

    /** @param array<string, string> $parameters */
    private function one(string $sql, array $parameters): ?SourceAccount
    {
        /** @var array{user_id: string, source: string, external_id: string, display_name: string, access_token: resource|string, refresh_token: resource|string, access_token_expires_at: string}|false $row */
        $row = $this->connection->fetchAssociative($sql, $parameters);
        if (false === $row) {
            return null;
        }
        $tokens = new Tokens(
            new AccessToken($this->cipher->decrypt(self::bytes($row['access_token']))),
            new RefreshToken($this->cipher->decrypt(self::bytes($row['refresh_token']))),
            new \DateTimeImmutable($row['access_token_expires_at']),
        );

        return SourceAccount::opened(UserId::fromString($row['user_id']), $row['source'], $row['external_id'], $row['display_name'], $tokens);
    }

    /** @param resource|string $column PostgreSQL hands bytea out as a stream */
    private static function bytes(mixed $column): string
    {
        return \is_string($column) ? $column : (string) stream_get_contents($column);
    }
}
