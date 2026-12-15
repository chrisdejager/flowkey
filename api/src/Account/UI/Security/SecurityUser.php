<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use App\Shared\Domain\UserId;
use Symfony\Component\Security\Core\User\UserInterface;

/** The logged-in user as Symfony Security keeps her in the session: our user id and her name. */
final readonly class SecurityUser implements UserInterface
{
    public function __construct(private UserId $id, private string $displayName)
    {
    }

    public function id(): UserId
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->id->toString();
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function displayName(): string
    {
        return $this->displayName;
    }
}
