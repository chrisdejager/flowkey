<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use App\Shared\Domain\UserId;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The logged-in user as Symfony Security keeps her in the session: our user id, her name, and when she last logged
 * out. The last is in the remember-me signature (config/packages/security.yaml) and in isEqualTo, so a logout ends
 * every remember-me cookie and every session of hers from before it.
 */
final readonly class SecurityUser implements UserInterface, EquatableInterface
{
    public function __construct(private UserId $id, private string $displayName, private ?string $loggedOutAt = null)
    {
    }

    /** For the remember-me signature (signature_properties: loggedOutAt). */
    public function getLoggedOutAt(): ?string
    {
        return $this->loggedOutAt;
    }

    /** The session's copy of her against the one loaded anew for this request (AccountUserProvider::refreshUser). */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $user->getUserIdentifier() === $this->getUserIdentifier() && $user->loggedOutAt === $this->loggedOutAt;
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
