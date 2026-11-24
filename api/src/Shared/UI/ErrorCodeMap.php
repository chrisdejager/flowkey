<?php

declare(strict_types=1);

namespace App\Shared\UI;

/**
 * Implemented once per context (LibraryErrorCodes, PlaybackErrorCodes), so Shared never needs to know a context's
 * exceptions. Tagged `app.error_code_map` in services.yaml and read by ApiExceptionSubscriber.
 */
interface ErrorCodeMap
{
    /** @return array<class-string<\Throwable>, array{int, string}> exception class → [HTTP status, error code] */
    public function map(): array;
}
