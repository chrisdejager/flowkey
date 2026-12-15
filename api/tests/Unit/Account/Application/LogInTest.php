<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Application;

use App\Account\Application\LogIn;
use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogInTest extends TestCase
{
    private const string NEW_USER = '019ab0c0-1111-7000-8000-000000000001';

    /** @var array<string, SourceAccount> saved accounts by source and id */
    private array $saved = [];
    private LogIn $logIn;

    protected function setUp(): void
    {
        $this->logIn = new LogIn(new FakeIdentityProvider(), $this->repository());
    }

    #[Test]
    public function an_account_seen_for_the_first_time_gets_a_new_user(): void
    {
        $user = ($this->logIn)('fake:fake-dj', 'verifier');

        self::assertSame(self::NEW_USER, $user->toString());
        self::assertSame(['fake/fake-dj'], array_keys($this->saved));
        self::assertSame('Test DJ', $this->saved['fake/fake-dj']->displayName());
    }

    #[Test]
    public function a_known_account_is_its_user_again_with_the_name_of_now(): void
    {
        $known = SourceAccount::opened(UserId::fromString('019ab0c0-1111-7000-8000-0000000000aa'), 'fake', 'fake-dj', 'Old name');
        $this->saved['fake/fake-dj'] = $known;

        $user = ($this->logIn)('fake:fake-dj', 'verifier');

        self::assertSame('019ab0c0-1111-7000-8000-0000000000aa', $user->toString());
        self::assertSame('Test DJ', $known->displayName());
        self::assertSame($known, $this->saved['fake/fake-dj']);
    }

    #[Test]
    public function a_refused_login_stores_nothing(): void
    {
        try {
            ($this->logIn)('wrong', 'verifier');
            self::fail('The login should be refused.');
        } catch (LoginRefused) {
            self::assertSame([], $this->saved);
        }
    }

    #[Test]
    public function an_account_that_is_no_tester_stores_nothing(): void
    {
        try {
            ($this->logIn)('fake:'.FakeIdentityProvider::NOT_A_TESTER, 'verifier');
            self::fail('The login should be refused.');
        } catch (NotAllowedTester) {
            self::assertSame([], $this->saved);
        }
    }

    private function repository(): SourceAccountRepository
    {
        $saved = &$this->saved;

        return new class($saved, self::NEW_USER) implements SourceAccountRepository {
            /** @param array<string, SourceAccount> $saved */
            public function __construct(private array &$saved, private string $newUser)
            {
            }

            public function nextUserId(): UserId
            {
                return UserId::fromString($this->newUser);
            }

            public function byExternalId(string $source, string $externalId): ?SourceAccount
            {
                return $this->saved[$source.'/'.$externalId] ?? null;
            }

            public function save(SourceAccount $account): void
            {
                $this->saved[$account->source().'/'.$account->externalId()] = $account;
            }
        };
    }
}
