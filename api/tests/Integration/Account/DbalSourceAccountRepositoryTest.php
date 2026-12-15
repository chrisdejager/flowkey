<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account;

use App\Account\Domain\SourceAccount;
use App\Account\Infrastructure\Dbal\DbalSourceAccountRepository;
use App\Account\Infrastructure\Dbal\DbalUserQuery;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;

final class DbalSourceAccountRepositoryTest extends DatabaseTestCase
{
    private DbalSourceAccountRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DbalSourceAccountRepository($this->connection());
    }

    #[Test]
    public function a_new_account_writes_its_user_and_is_found_by_the_sources_id(): void
    {
        $user = $this->repository->nextUserId();
        $this->repository->save(SourceAccount::opened($user, 'fake', 'fake-dj', 'Test DJ'));

        $found = $this->repository->byExternalId('fake', 'fake-dj');

        self::assertNotNull($found);
        self::assertSame($user->toString(), $found->user()->toString());
        self::assertSame('fake', $found->source());
        self::assertSame('fake-dj', $found->externalId());
        self::assertSame('Test DJ', $found->displayName());
        self::assertSame('Test DJ', new DbalUserQuery($this->connection())->displayName($user));
    }

    #[Test]
    public function the_id_is_per_source(): void
    {
        $this->repository->save(SourceAccount::opened($this->repository->nextUserId(), 'fake', 'fake-dj', 'Test DJ'));

        self::assertNull($this->repository->byExternalId('spotify', 'fake-dj'));
        self::assertNull($this->repository->byExternalId('fake', 'other-dj'));
    }

    #[Test]
    public function saving_again_renames_her_and_keeps_one_account(): void
    {
        $account = SourceAccount::opened($this->repository->nextUserId(), 'fake', 'fake-dj', 'Test DJ');
        $this->repository->save($account);
        $account->loggedInAgain('DJ Renamed');

        $this->repository->save($account);

        self::assertSame('DJ Renamed', $this->repository->byExternalId('fake', 'fake-dj')?->displayName());
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM source_account'));
        self::assertSame(2, $this->connection()->fetchOne('SELECT count(*) FROM app_user'), 'hers and the test user');
    }

    #[Test]
    public function new_user_ids_differ(): void
    {
        self::assertNotSame($this->repository->nextUserId()->toString(), $this->repository->nextUserId()->toString());
    }

    #[Test]
    public function an_unknown_user_has_no_name(): void
    {
        $query = new DbalUserQuery($this->connection());

        self::assertSame(TestUser::NAME, $query->displayName(TestUser::id()));
        self::assertNull($query->displayName(UserId::fromString('019ab0c0-0000-7000-8000-0000000000ee')));
    }
}
