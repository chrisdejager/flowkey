<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/** A login that ends on the login screen, with the reason it shows: not_allowed or login_failed. */
final class LoginNotAccepted extends AuthenticationException
{
    public const string NOT_ALLOWED = 'not_allowed';
    public const string FAILED = 'login_failed';

    /** @param self::NOT_ALLOWED|self::FAILED $reason */
    public function __construct(public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('Login not accepted: %s.', $reason), previous: $previous);
    }
}
