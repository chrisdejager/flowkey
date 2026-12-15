<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

/** Who she is at the source: the id of her account there and the name she shows. */
final readonly class Profile
{
    public function __construct(public string $externalId, public string $displayName)
    {
    }
}
