<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Domain;

use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\Tokens;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceAccountTest extends TestCase
{
    #[Test]
    public function an_opened_account_keeps_its_user_source_id_name_and_tokens(): void
    {
        $tokens = self::tokens('a1', 'r1', '2026-12-15T11:00:00+00:00');
        $account = SourceAccount::opened(UserId::fromString('019ab0c0-1111-7000-8000-000000000001'), 'spotify', 'her-id', 'Her', $tokens);

        self::assertSame('019ab0c0-1111-7000-8000-000000000001', $account->user()->toString());
        self::assertSame('spotify', $account->source());
        self::assertSame('her-id', $account->externalId());
        self::assertSame('Her', $account->displayName());
        self::assertSame($tokens, $account->tokens());
        self::assertSame('r1', $account->refreshToken()->value);
    }

    #[Test]
    public function a_new_login_renames_it_and_replaces_its_tokens(): void
    {
        $account = self::account();
        $tokens = self::tokens('a2', 'r2', '2026-12-15T12:00:00+00:00');

        $account->loggedInAgain('Her, renamed', $tokens);

        self::assertSame('Her, renamed', $account->displayName());
        self::assertSame($tokens, $account->tokens());
    }

    #[Test]
    public function a_refresh_replaces_the_tokens_only(): void
    {
        $account = self::account();
        $tokens = self::tokens('a2', 'r2', '2026-12-15T12:00:00+00:00');

        $account->refreshed($tokens);

        self::assertSame('Her', $account->displayName());
        self::assertSame($tokens, $account->tokens());
    }

    #[Test]
    public function the_access_token_is_used_until_a_minute_before_it_expires(): void
    {
        $account = self::account();

        self::assertSame('a1', $account->accessToken(new \DateTimeImmutable('2026-12-15T10:58:59+00:00'))?->value);
        self::assertNull($account->accessToken(new \DateTimeImmutable('2026-12-15T10:59:00+00:00')));
        self::assertNull($account->accessToken(new \DateTimeImmutable('2026-12-15T11:30:00+00:00')));
    }

    private static function account(): SourceAccount
    {
        return SourceAccount::opened(UserId::fromString('019ab0c0-1111-7000-8000-000000000001'), 'spotify', 'her-id', 'Her',
            self::tokens('a1', 'r1', '2026-12-15T11:00:00+00:00'));
    }

    private static function tokens(string $access, string $refresh, string $expiresAt): Tokens
    {
        return new Tokens(new AccessToken($access), new RefreshToken($refresh), new \DateTimeImmutable($expiresAt));
    }
}
