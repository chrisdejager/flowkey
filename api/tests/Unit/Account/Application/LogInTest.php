<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Application;

use App\Account\Application\LogIn;
use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\Tokens;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Shared\Domain\UserId;
use App\Tests\Support\InMemorySourceAccounts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogInTest extends TestCase
{
    private const string NEW_USER = '019ab0c0-1111-7000-8000-000000000001';

    private InMemorySourceAccounts $accounts;
    private LogIn $logIn;

    protected function setUp(): void
    {
        $this->accounts = new InMemorySourceAccounts(self::NEW_USER);
        $this->logIn = new LogIn(new FakeIdentityProvider(), $this->accounts);
    }

    #[Test]
    public function an_account_seen_for_the_first_time_gets_a_new_user_with_the_tokens_of_the_login(): void
    {
        $user = ($this->logIn)('fake:fake-dj', 'verifier');

        self::assertSame(self::NEW_USER, $user->toString());
        self::assertSame(['fake/fake-dj'], array_keys($this->accounts->saved));
        self::assertSame('Test DJ', $this->accounts->saved['fake/fake-dj']->displayName());
        self::assertSame('fake-refresh:fake-dj', $this->accounts->saved['fake/fake-dj']->refreshToken()->value);
    }

    #[Test]
    public function a_known_account_is_its_user_again_with_the_name_and_tokens_of_now(): void
    {
        $this->accounts->save(SourceAccount::opened(UserId::fromString('019ab0c0-1111-7000-8000-0000000000aa'), 'fake', 'fake-dj', 'Old name',
            new Tokens(new AccessToken('old'), new RefreshToken('old-refresh'), new \DateTimeImmutable('2026-01-01'))));

        $user = ($this->logIn)('fake:fake-dj', 'verifier');

        $saved = $this->accounts->saved['fake/fake-dj'];
        self::assertSame('019ab0c0-1111-7000-8000-0000000000aa', $user->toString());
        self::assertSame('019ab0c0-1111-7000-8000-0000000000aa', $saved->user()->toString());
        self::assertSame('Test DJ', $saved->displayName());
        self::assertSame('fake-refresh:fake-dj', $saved->refreshToken()->value);
        self::assertCount(1, $this->accounts->saved);
    }

    #[Test]
    public function a_refused_login_stores_nothing(): void
    {
        try {
            ($this->logIn)('wrong', 'verifier');
            self::fail('The login should be refused.');
        } catch (LoginRefused) {
            self::assertSame([], $this->accounts->saved);
        }
    }

    #[Test]
    public function an_account_that_is_no_tester_stores_nothing(): void
    {
        try {
            ($this->logIn)('fake:'.FakeIdentityProvider::NOT_A_TESTER, 'verifier');
            self::fail('The login should be refused.');
        } catch (NotAllowedTester) {
            self::assertSame([], $this->accounts->saved);
        }
    }
}
