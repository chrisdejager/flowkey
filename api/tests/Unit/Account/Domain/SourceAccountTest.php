<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Domain;

use App\Account\Domain\SourceAccount;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceAccountTest extends TestCase
{
    #[Test]
    public function an_opened_account_keeps_its_user_source_id_and_name_and_a_new_login_renames_it(): void
    {
        $account = SourceAccount::opened(UserId::fromString('019ab0c0-1111-7000-8000-000000000001'), 'spotify', 'her-id', 'Her');

        self::assertSame('019ab0c0-1111-7000-8000-000000000001', $account->user()->toString());
        self::assertSame('spotify', $account->source());
        self::assertSame('her-id', $account->externalId());
        self::assertSame('Her', $account->displayName());

        $account->loggedInAgain('Her, renamed');

        self::assertSame('Her, renamed', $account->displayName());
    }
}
