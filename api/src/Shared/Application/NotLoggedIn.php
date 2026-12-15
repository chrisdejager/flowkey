<?php

declare(strict_types=1);

namespace App\Shared\Application;

/** Nobody is logged in for this request or worker run: the API answers 401 not_logged_in (SharedErrorCodes). */
final class NotLoggedIn extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Nobody is logged in.');
    }
}
