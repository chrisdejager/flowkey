<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account;

use App\Account\Application\AccessTokens;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\Tokens;
use App\Account\Infrastructure\Dbal\DbalSourceAccountRepository;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Account\Infrastructure\TokenCipher;
use App\Shared\Application\ActingUser;
use App\Shared\Infrastructure\DbalTransaction;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\MockClock;

/** The refresh of her token against the real database: it commits on its own, never with other work. */
final class AccessTokensTest extends DatabaseTestCase
{
    private const string KEY = 'AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=';

    private DbalSourceAccountRepository $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new DbalSourceAccountRepository($this->connection(), new TokenCipher(['k1' => self::KEY], 'k1'));
        $this->accounts->save(SourceAccount::opened(TestUser::id(), 'fake', 'her', 'Her',
            new Tokens(new AccessToken('expired'), new RefreshToken('fake-refresh:her'), new \DateTimeImmutable('2026-12-15T10:00:00+00:00'))));
    }

    #[Test]
    public function a_refresh_is_committed_when_it_returns(): void
    {
        $token = $this->tokens()->current();

        self::assertSame('fake-access:her', $token->value);
        $elsewhere = new DbalSourceAccountRepository(DriverManager::getConnection($this->connection()->getParams()), new TokenCipher(['k1' => self::KEY], 'k1'));
        self::assertSame('fake-access:her', $elsewhere->forUser(TestUser::id(), 'fake')?->tokens()->access->value);
    }

    #[Test]
    public function inside_other_work_it_refuses_so_a_rollback_of_that_work_cannot_take_a_refresh_with_it(): void
    {
        $this->connection()->beginTransaction();
        try {
            $this->tokens()->current();
            self::fail('A token inside an open transaction should be refused.');
        } catch (\LogicException) {
            $this->connection()->rollBack();
        }

        self::assertSame('expired', $this->accounts->forUser(TestUser::id(), 'fake')?->tokens()->access->value);
        self::assertSame('fake-access:her', $this->tokens()->current()->value);
    }

    private function tokens(): AccessTokens
    {
        $acting = new ActingUser();
        $acting->actAs(TestUser::id());

        return new AccessTokens($acting, $this->accounts, new FakeIdentityProvider(), new DbalTransaction($this->connection()), new MockClock('2026-12-15T10:30:00+00:00'));
    }
}
