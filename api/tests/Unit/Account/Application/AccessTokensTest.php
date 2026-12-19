<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Application;

use App\Account\Application\AccessTokens;
use App\Account\Application\Port\LoginRefused;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\Tokens;
use App\Account\Domain\TokensNotReadable;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Shared\Application\ActingUser;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Domain\UserId;
use App\Tests\Support\InlineTransaction;
use App\Tests\Support\InMemorySourceAccounts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class AccessTokensTest extends TestCase
{
    private const string HER = '019ab0c0-1111-7000-8000-0000000000aa';

    private InMemorySourceAccounts $accounts;
    private ActingUser $acting;
    private InlineTransaction $transaction;

    protected function setUp(): void
    {
        $this->accounts = new InMemorySourceAccounts();
        $this->acting = new ActingUser();
        $this->acting->actAs(UserId::fromString(self::HER));
        $this->transaction = new InlineTransaction();
    }

    #[Test]
    public function a_valid_token_comes_from_her_account_without_a_refresh_or_a_lock(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T11:00:00+00:00');

        self::assertSame('stored', $this->tokens('2026-12-15T10:30:00+00:00')->current()->value);
        self::assertSame(0, $this->accounts->locks);
        self::assertSame(0, $this->transaction->runs);
    }

    #[Test]
    public function an_expired_token_is_refreshed_under_the_lock_and_saved(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T10:00:00+00:00');

        $token = $this->tokens('2026-12-15T10:30:00+00:00')->current();

        self::assertSame('fake-access:her', $token->value);
        self::assertSame(1, $this->accounts->locks);
        self::assertSame(1, $this->transaction->runs);
        self::assertSame('fake-access:her', $this->accounts->saved['fake/her']->tokens()->access->value);
    }

    #[Test]
    public function a_token_refreshed_meanwhile_by_another_process_is_used_without_a_second_refresh(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T10:00:00+00:00');
        $accounts = new class($this->accounts) extends InMemorySourceAccounts {
            public function __construct(private readonly InMemorySourceAccounts $inner)
            {
                parent::__construct();
            }

            public function forUser(UserId $user, string $source): ?SourceAccount
            {
                return $this->inner->forUser($user, $source);
            }

            public function lockedFor(UserId $user, string $source): ?SourceAccount
            {
                // The worker refreshed it while this request waited for the lock.
                $account = $this->inner->forUser($user, $source);
                $account?->refreshed(new Tokens(new AccessToken('by-the-worker'), new RefreshToken('fake-refresh:her'), new \DateTimeImmutable('2026-12-15T11:30:00+00:00')));

                return $account;
            }

            public function save(SourceAccount $account): void
            {
                throw new \LogicException('Nothing to save: the token was fresh.');
            }
        };

        $token = new AccessTokens($this->acting, $accounts, new FakeIdentityProvider(), $this->transaction, new MockClock('2026-12-15T10:30:00+00:00'))->current();

        self::assertSame('by-the-worker', $token->value);
    }

    #[Test]
    public function a_refused_refresh_means_she_is_not_logged_in_and_nothing_changes(): void
    {
        $this->hers('revoked', '2026-12-15T10:00:00+00:00');

        try {
            $this->tokens('2026-12-15T10:30:00+00:00')->current();
            self::fail('A refused refresh should end her login.');
        } catch (LoginNoLongerAccepted $e) {
            self::assertStringContainsString('refresh', $e->getMessage());
            self::assertSame('stored', $this->accounts->saved['fake/her']->tokens()->access->value);
        }
    }

    #[Test]
    public function a_token_the_source_refused_before_its_expiry_is_refreshed_under_the_lock_and_saved(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T11:00:00+00:00');

        $token = $this->tokens('2026-12-15T10:30:00+00:00')->refreshedAfter(new AccessToken('stored'));

        self::assertSame('fake-access:her', $token->value);
        self::assertSame(1, $this->accounts->locks);
        self::assertSame(1, $this->transaction->runs);
        self::assertSame('fake-access:her', $this->accounts->saved['fake/her']->tokens()->access->value);
    }

    #[Test]
    public function a_refused_token_another_process_replaced_meanwhile_is_not_refreshed_again(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T11:00:00+00:00');

        $token = $this->tokens('2026-12-15T10:30:00+00:00')->refreshedAfter(new AccessToken('an-older-one'));

        self::assertSame('stored', $token->value);
        self::assertSame(1, $this->accounts->locks);
        self::assertSame('fake-refresh:her', $this->accounts->saved['fake/her']->refreshToken()->value, 'not refreshed');
    }

    #[Test]
    public function a_refused_refresh_after_a_refused_token_means_the_source_no_longer_accepts_her_login(): void
    {
        $this->hers('revoked', '2026-12-15T11:00:00+00:00');

        try {
            $this->tokens('2026-12-15T10:30:00+00:00')->refreshedAfter(new AccessToken('stored'));
            self::fail('A refused refresh should end her login.');
        } catch (LoginNoLongerAccepted $e) {
            self::assertInstanceOf(LoginRefused::class, $e->getPrevious());
            self::assertSame('stored', $this->accounts->saved['fake/her']->tokens()->access->value);
        }
    }

    #[Test]
    public function a_refresh_after_a_refused_token_is_refused_inside_an_open_transaction_too(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T11:00:00+00:00');
        $this->transaction->open = true;

        $this->expectException(\LogicException::class);

        $this->tokens('2026-12-15T10:30:00+00:00')->refreshedAfter(new AccessToken('stored'));
    }

    #[Test]
    public function a_refresh_after_a_refused_token_without_an_account_is_not_logged_in(): void
    {
        try {
            $this->tokens('2026-12-15T10:30:00+00:00')->refreshedAfter(new AccessToken('stored'));
            self::fail('No account should be no login.');
        } catch (NotLoggedIn $e) {
            self::assertNotInstanceOf(LoginNoLongerAccepted::class, $e);
        }
    }

    #[Test]
    public function tokens_that_cannot_be_opened_at_a_refresh_after_a_refused_token_mean_she_is_not_logged_in(): void
    {
        $accounts = new class extends InMemorySourceAccounts {
            public function lockedFor(UserId $user, string $source): ?SourceAccount
            {
                throw new TokensNotReadable('sealed with a key that is gone');
            }
        };

        try {
            new AccessTokens($this->acting, $accounts, new FakeIdentityProvider(), $this->transaction, new MockClock('2026-12-15T10:30:00+00:00'))
                ->refreshedAfter(new AccessToken('stored'));
            self::fail('Tokens that cannot be opened should end her login.');
        } catch (NotLoggedIn $e) {
            self::assertInstanceOf(TokensNotReadable::class, $e->getPrevious());
        }
    }

    #[Test]
    public function inside_an_open_transaction_it_refuses_before_it_reads_or_refreshes(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T10:00:00+00:00');
        $this->transaction->open = true;

        try {
            $this->tokens('2026-12-15T10:30:00+00:00')->current();
            self::fail('A token inside an open transaction should be refused.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('outside a transaction', $e->getMessage());
            self::assertSame(0, $this->accounts->locks);
            self::assertSame('stored', $this->accounts->saved['fake/her']->tokens()->access->value);
        }
    }

    #[Test]
    public function tokens_that_cannot_be_opened_mean_she_is_not_logged_in(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T11:00:00+00:00');
        $accounts = new class extends InMemorySourceAccounts {
            public function forUser(UserId $user, string $source): ?SourceAccount
            {
                throw new TokensNotReadable('sealed with a key that is gone');
            }
        };

        try {
            new AccessTokens($this->acting, $accounts, new FakeIdentityProvider(), $this->transaction, new MockClock('2026-12-15T10:30:00+00:00'))->current();
            self::fail('Tokens that cannot be opened should end her login.');
        } catch (NotLoggedIn $e) {
            self::assertInstanceOf(TokensNotReadable::class, $e->getPrevious());
        }
    }

    #[Test]
    public function her_id_at_the_source_comes_from_her_account_without_a_refresh_or_a_lock(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T10:00:00+00:00');

        self::assertSame('her', $this->tokens('2026-12-15T10:30:00+00:00')->accountId());
        self::assertSame([0, 0], [$this->accounts->locks, $this->transaction->runs]);
    }

    #[Test]
    public function her_id_at_the_source_without_an_account_there_is_not_logged_in(): void
    {
        $this->expectException(NotLoggedIn::class);

        $this->tokens('2026-12-15T10:30:00+00:00')->accountId();
    }

    #[Test]
    public function nobody_acting_is_not_logged_in(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T11:00:00+00:00');
        $this->acting->forget();

        $this->expectException(NotLoggedIn::class);

        $this->tokens('2026-12-15T10:30:00+00:00')->current();
    }

    #[Test]
    public function a_user_without_an_account_at_the_source_is_not_logged_in(): void
    {
        $this->expectException(NotLoggedIn::class);

        $this->tokens('2026-12-15T10:30:00+00:00')->current();
    }

    #[Test]
    public function an_account_gone_before_the_lock_is_not_logged_in(): void
    {
        $this->hers('fake-refresh:her', '2026-12-15T10:00:00+00:00');
        $accounts = new class($this->accounts) extends InMemorySourceAccounts {
            public function __construct(private readonly InMemorySourceAccounts $inner)
            {
                parent::__construct();
            }

            public function forUser(UserId $user, string $source): ?SourceAccount
            {
                return $this->inner->forUser($user, $source);
            }

            public function lockedFor(UserId $user, string $source): ?SourceAccount
            {
                return null;
            }
        };

        $this->expectException(NotLoggedIn::class);

        new AccessTokens($this->acting, $accounts, new FakeIdentityProvider(), $this->transaction, new MockClock('2026-12-15T10:30:00+00:00'))->current();
    }

    private function hers(string $refresh, string $expiresAt): void
    {
        $this->accounts->save(SourceAccount::opened(UserId::fromString(self::HER), 'fake', 'her', 'Her',
            new Tokens(new AccessToken('stored'), new RefreshToken($refresh), new \DateTimeImmutable($expiresAt))));
    }

    private function tokens(string $now): AccessTokens
    {
        return new AccessTokens($this->acting, $this->accounts, new FakeIdentityProvider(), $this->transaction, new MockClock($now));
    }
}
