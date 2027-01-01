<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account;

use App\Account\Application\Query\UserView;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\Tokens;
use App\Account\Domain\TokensNotReadable;
use App\Account\Infrastructure\TokenCipher;
use App\Account\Infrastructure\TokenNotDecryptable;
use App\Account\Infrastructure\Dbal\DbalSourceAccountRepository;
use App\Account\Infrastructure\Dbal\DbalUserQuery;
use App\Account\Infrastructure\Dbal\DbalUserSessions;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Test;

final class DbalSourceAccountRepositoryTest extends DatabaseTestCase
{
    private DbalSourceAccountRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DbalSourceAccountRepository($this->connection(), self::cipher());
    }

    #[Test]
    public function a_new_account_writes_its_user_and_is_found_by_the_sources_id(): void
    {
        $user = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($user, 'fake', 'fake-dj', 'Test DJ', self::tokens()));

        $found = $this->repository->forUser($user, 'fake');

        self::assertSame($user->toString(), $this->repository->userOf('fake', 'fake-dj')?->toString());
        self::assertNotNull($found);
        self::assertSame($user->toString(), $found->user()->toString());
        self::assertSame('fake', $found->source());
        self::assertSame('fake-dj', $found->externalId());
        self::assertSame('Test DJ', $found->displayName());
        self::assertSame('Test DJ', new DbalUserQuery($this->connection())->user($user)?->displayName);
    }

    #[Test]
    public function names_everyone_with_an_account_at_a_source(): void
    {
        $first = $this->repository->nextUserId();
        $second = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($first, 'fake', 'first', 'First DJ', self::tokens()));
        $this->repository->save(SourceAccount::opened($second, 'fake', 'second', 'Second DJ', self::tokens()));
        $this->repository->save(SourceAccount::opened($this->repository->nextUserId(), 'spotify', 'third', 'Third DJ', self::tokens()));

        $users = array_map(static fn (UserId $user): string => $user->toString(), $this->repository->usersOf('fake'));

        self::assertEqualsCanonicalizing([$first->toString(), $second->toString()], $users);
    }

    #[Test]
    public function the_id_is_per_source(): void
    {
        $this->repository->save(SourceAccount::opened($this->repository->nextUserId(), 'fake', 'fake-dj', 'Test DJ', self::tokens()));

        self::assertNull($this->repository->userOf('spotify', 'fake-dj'));
        self::assertNull($this->repository->userOf('fake', 'other-dj'));
    }

    #[Test]
    public function saving_again_renames_the_dj_and_keeps_one_account(): void
    {
        $user = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($user, 'fake', 'fake-dj', 'Test DJ', self::tokens()));

        $this->repository->save(SourceAccount::opened($user, 'fake', 'fake-dj', 'DJ Renamed', self::tokens('access-2')));

        $found = $this->repository->forUser($user, 'fake');
        self::assertSame('DJ Renamed', $found?->displayName());
        self::assertSame('access-2', $found->tokens()->access->value);
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM source_account'));
        self::assertSame(2, $this->connection()->fetchOne('SELECT count(*) FROM app_user'), 'theirs and the test user');
    }

    #[Test]
    public function new_user_ids_differ(): void
    {
        self::assertNotSame($this->repository->nextUserId()->toString(), $this->repository->nextUserId()->toString());
    }

    #[Test]
    public function an_unknown_user_is_none(): void
    {
        $query = new DbalUserQuery($this->connection());

        self::assertEquals(new UserView(TestUser::NAME, null), $query->user(TestUser::id()));
        self::assertNull($query->user(UserId::fromString('019ab0c0-0000-7000-8000-0000000000ee')));
    }

    #[Test]
    public function a_logout_is_recorded_for_the_dj_only(): void
    {
        $other = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($other, 'fake', 'other-dj', 'Other DJ', self::tokens()));

        new DbalUserSessions($this->connection())->loggedOut(TestUser::id(), new \DateTimeImmutable('2026-12-15T10:00:00.123456+00:00'));

        $query = new DbalUserQuery($this->connection());
        self::assertSame('2026-12-15 10:00:00.123456+00', $query->user(TestUser::id())?->loggedOutAt);
        self::assertNull($query->user($other)?->loggedOutAt);
    }

    #[Test]
    public function the_tokens_come_back_as_saved_but_are_stored_sealed(): void
    {
        $user = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($user, 'spotify', 'dj-id', 'DJ', self::tokens()));

        $found = $this->repository->forUser($user, 'spotify');

        self::assertEquals(self::tokens(), $found?->tokens());
        $stored = $this->connection()->fetchOne("SELECT encode(access_token, 'escape') || encode(refresh_token, 'escape') FROM source_account");
        self::assertIsString($stored);
        self::assertStringNotContainsString('dj-access', $stored);
        self::assertStringNotContainsString('dj-refresh', $stored);
        self::assertNull($this->repository->forUser($user, 'fake'));
        self::assertNull($this->repository->forUser(TestUser::id(), 'spotify'));
    }

    #[Test]
    public function a_refresh_is_saved_over_the_old_tokens(): void
    {
        $user = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($user, 'spotify', 'dj-id', 'DJ', self::tokens()));
        $account = $this->repository->lockedFor($user, 'spotify');
        self::assertNotNull($account);

        $account->refreshed(self::tokens('access-2'));
        $this->repository->save($account);

        self::assertSame('access-2', $this->repository->forUser($user, 'spotify')?->tokens()->access->value);
        self::assertNull($this->repository->lockedFor(TestUser::id(), 'spotify'));
    }

    #[Test]
    public function the_locked_account_waits_for_the_transaction_that_holds_it(): void
    {
        $user = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($user, 'spotify', 'dj-id', 'DJ', self::tokens()));
        $other = DriverManager::getConnection($this->connection()->getParams());

        $this->connection()->beginTransaction();
        try {
            self::assertNotNull($this->repository->lockedFor($user, 'spotify'));
            $other->beginTransaction();
            $other->executeStatement("SET LOCAL lock_timeout = '50ms'");
            $this->expectException(DriverException::class);
            $this->expectExceptionMessage('Lock not available');
            $other->executeQuery('SELECT 1 FROM source_account WHERE user_id = ? FOR UPDATE', [$user->toString()]);
        } finally {
            if ($other->isTransactionActive()) {
                $other->rollBack();
            }
            $other->close();
            $this->connection()->rollBack();
        }
    }

    #[Test]
    public function tokens_sealed_with_a_key_that_is_gone_are_not_readable_but_the_account_is_still_the_djs(): void
    {
        $user = $this->repository->nextUserId();
        new DbalSourceAccountRepository($this->connection(), new TokenCipher(['old' => 'ICEiIyQlJicoKSorLC0uLzAxMjM0NTY3ODk6Ozw9Pj8='], 'old'))
            ->save(SourceAccount::opened($user, 'spotify', 'dj-id', 'DJ', self::tokens()));

        self::assertSame($user->toString(), $this->repository->userOf('spotify', 'dj-id')?->toString());
        foreach ([fn () => $this->repository->forUser($user, 'spotify'), fn () => $this->repository->lockedFor($user, 'spotify')] as $read) {
            try {
                $read();
                self::fail('Tokens sealed with a key that is gone should not be readable.');
            } catch (TokensNotReadable $e) {
                self::assertInstanceOf(TokenNotDecryptable::class, $e->getPrevious());
            }
        }
    }

    private static function cipher(): TokenCipher
    {
        return new TokenCipher(['test' => 'AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8='], 'test');
    }

    private static function tokens(string $access = 'dj-access'): Tokens
    {
        return new Tokens(new AccessToken($access), new RefreshToken('dj-refresh'), new \DateTimeImmutable('2026-12-15T11:00:00.000000+00:00'));
    }
}
