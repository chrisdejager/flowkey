<?php

declare(strict_types=1);

namespace App\Shared\UI;

use App\Shared\Application\NotLoggedIn;

/** The refusals every context's endpoints share. */
final class SharedErrorCodes implements ErrorCodeMap
{
    public function map(): array
    {
        return [
            InvalidCommand::class => [400, 'invalid_command'],
            InvalidQuery::class => [400, 'invalid_query'],
            NotLoggedIn::class => [401, 'not_logged_in'],
            UnsupportedMediaType::class => [415, 'unsupported_media_type'],
        ];
    }
}
