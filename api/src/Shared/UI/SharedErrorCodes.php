<?php

declare(strict_types=1);

namespace App\Shared\UI;

/** The refusals every context's endpoints share. */
final class SharedErrorCodes implements ErrorCodeMap
{
    public function map(): array
    {
        return [InvalidCommand::class => [400, 'invalid_command'], InvalidQuery::class => [400, 'invalid_query']];
    }
}
