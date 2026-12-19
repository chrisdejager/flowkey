<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\UI;

use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\SourceBusy;
use App\Shared\UI\InvalidCommand;
use App\Shared\UI\InvalidQuery;
use App\Shared\UI\SharedErrorCodes;
use App\Shared\UI\UnsupportedMediaType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SharedErrorCodesTest extends TestCase
{
    #[Test]
    public function maps_the_shared_refusals(): void
    {
        self::assertSame([
            InvalidCommand::class => [400, 'invalid_command'],
            InvalidQuery::class => [400, 'invalid_query'],
            NotLoggedIn::class => [401, 'not_logged_in'],
            SourceBusy::class => [503, 'source_unavailable'],
            UnsupportedMediaType::class => [415, 'unsupported_media_type'],
        ], new SharedErrorCodes()->map());
    }
}
