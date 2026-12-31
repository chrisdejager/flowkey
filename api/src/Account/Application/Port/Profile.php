<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

/** Who the DJ is at the source: the id of their account there and the name the DJ shows. */
final readonly class Profile
{
    public function __construct(public string $externalId, public string $displayName)
    {
    }
}
