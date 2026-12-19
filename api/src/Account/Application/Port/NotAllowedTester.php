<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

/** The source let her log in but refuses Flowkey her profile: her account is not on the app's list of testers. */
final class NotAllowedTester extends \RuntimeException
{
}
