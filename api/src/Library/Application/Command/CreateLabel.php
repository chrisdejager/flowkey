<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/** Create one of the DJ's labels (POST /api/commands/create-label). The client makes the id, so a retry is a no-op. */
final readonly class CreateLabel
{
    public function __construct(public string $labelId, public string $name)
    {
    }
}
