<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

/** The source did not accept the login: the DJ denied access, the code was wrong or used, or the source failed. */
final class LoginRefused extends \RuntimeException
{
}
