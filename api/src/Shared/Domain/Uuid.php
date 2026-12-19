<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * UUID format check in plain PHP, so the domain's ids can validate themselves without a library.
 */
final class Uuid
{
    /**
     * Whether the string is a well-formed UUID in its canonical lowercase form (any version).
     *
     * @phpstan-assert-if-true =non-empty-string $uuid
     */
    public static function isValid(string $uuid): bool
    {
        return 1 === preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuid);
    }
}
