<?php

declare(strict_types=1);

namespace App\Shared\Application;

/** On a property of a command that holds the DJ's own text: the command log shows that it was there, not what it says. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class NotLogged
{
}
