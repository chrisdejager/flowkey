<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\UI;

use App\Account\Application\Query\UserQuery;
use App\Account\Application\Query\UserView;
use App\Account\UI\Security\AccountUserProvider;
use App\Account\UI\Security\SecurityUser;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class AccountUserProviderTest extends TestCase
{
    private const string USER = '019ab0c0-0000-7000-8000-000000000001';

    #[Test]
    public function loads_a_known_user_with_the_djs_name(): void
    {
        $user = self::provider()->loadUserByIdentifier(self::USER);

        self::assertSame(self::USER, $user->getUserIdentifier());
        self::assertSame('Test DJ', $user->displayName());
        self::assertSame('2026-12-15 10:00:00+00', $user->getLoggedOutAt());
        self::assertSame($user->getUserIdentifier(), self::provider()->refreshUser($user)->getUserIdentifier());
        self::assertTrue(self::provider()->supportsClass(SecurityUser::class));
        self::assertFalse(self::provider()->supportsClass(\stdClass::class));
    }

    #[Test]
    public function an_identifier_that_is_no_user_id_is_no_user(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionMessage('No user not-a-uuid.');

        self::provider()->loadUserByIdentifier('not-a-uuid');
    }

    #[Test]
    public function a_user_who_is_gone_is_no_user(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionMessage('No user 019ab0c0-0000-7000-8000-0000000000ff.');

        self::provider()->loadUserByIdentifier('019ab0c0-0000-7000-8000-0000000000ff');
    }

    private static function provider(): AccountUserProvider
    {
        return new AccountUserProvider(new class implements UserQuery {
            public function user(UserId $user): ?UserView
            {
                return '019ab0c0-0000-7000-8000-000000000001' === $user->toString() ? new UserView('Test DJ', '2026-12-15 10:00:00+00') : null;
            }
        });
    }
}
