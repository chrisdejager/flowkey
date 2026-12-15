<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Dbal;

use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Plain SQL instead of the ORM: the tokens that join the account later are encrypted here, explicitly, not by a
 * Doctrine type or a lifecycle hook (AGENTS.md). Saving is an upsert, so saving an account twice changes nothing.
 */
final readonly class DbalSourceAccountRepository implements SourceAccountRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function nextUserId(): UserId
    {
        return UserId::fromString(Uuid::v7()->toRfc4122());
    }

    public function byExternalId(string $source, string $externalId): ?SourceAccount
    {
        /** @var array{user_id: string, display_name: string}|false $row */
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT a.user_id, u.display_name FROM source_account a JOIN app_user u ON u.id = a.user_id
            WHERE a.source = :source AND a.external_id = :external
            SQL, ['source' => $source, 'external' => $externalId]);

        return false === $row ? null : SourceAccount::opened(UserId::fromString($row['user_id']), $source, $externalId, $row['display_name']);
    }

    public function save(SourceAccount $account): void
    {
        $this->connection->transactional(function (Connection $connection) use ($account): void {
            $connection->executeStatement(<<<'SQL'
                INSERT INTO app_user (id, display_name) VALUES (:id, :name)
                ON CONFLICT (id) DO UPDATE SET display_name = EXCLUDED.display_name
                SQL, ['id' => $account->user()->toString(), 'name' => $account->displayName()]);
            $connection->executeStatement(<<<'SQL'
                INSERT INTO source_account (user_id, source, external_id) VALUES (:user, :source, :external)
                ON CONFLICT (user_id, source) DO NOTHING
                SQL, ['user' => $account->user()->toString(), 'source' => $account->source(), 'external' => $account->externalId()]);
        });
    }
}
