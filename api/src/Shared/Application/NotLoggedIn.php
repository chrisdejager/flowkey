<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Nobody is logged in for this request or worker run: the API answers 401 not_logged_in (SharedErrorCodes). Its
 * subclass LoginNoLongerAccepted is the case where the music source refused the DJ's login.
 */
class NotLoggedIn extends \RuntimeException
{
    public function __construct(string $message = 'Nobody is logged in.', ?\Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
