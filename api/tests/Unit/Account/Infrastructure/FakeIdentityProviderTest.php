<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Infrastructure;

use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Domain\AccessToken;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeIdentityProviderTest extends TestCase
{
    #[Test]
    public function it_is_the_fake_source(): void
    {
        self::assertSame('fake', new FakeIdentityProvider()->source());
    }

    #[Test]
    public function the_login_goes_straight_back_to_the_callback_as_test_dj(): void
    {
        self::assertSame('/api/auth/callback?code=fake%3Afake-dj&state=s%2B1', new FakeIdentityProvider()->authorizeUrl('s+1', 'challenge'));
    }

    #[Test]
    public function a_code_gives_tokens_whose_profile_is_its_user(): void
    {
        $provider = new FakeIdentityProvider();

        $tokens = $provider->exchange('fake:fake-dj', 'verifier');
        $profile = $provider->profile($tokens->access);

        self::assertSame('fake-dj', $profile->externalId);
        self::assertSame('Test DJ', $profile->displayName);
        self::assertSame('fake-refresh:fake-dj', $tokens->refresh->value);
        self::assertGreaterThan(new \DateTimeImmutable(), $tokens->expiresAt);
        self::assertLessThanOrEqual(new \DateTimeImmutable('+1 hour'), $tokens->expiresAt);
    }

    #[Test]
    public function another_user_is_named_by_her_id(): void
    {
        $provider = new FakeIdentityProvider();

        $profile = $provider->profile($provider->exchange('fake:second-dj', 'verifier')->access);

        self::assertSame('second-dj', $profile->externalId);
        self::assertSame('second-dj', $profile->displayName);
    }

    /** @return iterable<string, array{string}> */
    public static function unknownCodes(): iterable
    {
        yield 'no fake code' => ['abc'];
        yield 'a fake code without a user' => ['fake:'];
        yield 'fake later in the code' => ['x-fake:dj'];
    }

    #[Test]
    #[DataProvider('unknownCodes')]
    public function an_unknown_code_is_refused(string $code): void
    {
        $this->expectException(LoginRefused::class);
        $this->expectExceptionMessage(\sprintf('The fake identity provider knows no code "%s".', $code));

        new FakeIdentityProvider()->exchange($code, 'verifier');
    }

    #[Test]
    public function the_account_that_is_no_tester_has_no_profile(): void
    {
        $this->expectException(NotAllowedTester::class);
        $this->expectExceptionMessage('The fake identity provider refuses "not-a-tester" as a tester.');

        new FakeIdentityProvider()->profile(new AccessToken('fake-access:not-a-tester'));
    }
}
