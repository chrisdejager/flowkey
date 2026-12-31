<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

/** The source let the DJ log in but refuses Flowkey their profile: their account is not on the app's list of testers. */
final class NotAllowedTester extends \RuntimeException
{
}
