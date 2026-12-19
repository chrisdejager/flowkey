<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use App\Account\Application\Query\UserQuery;
use App\Shared\Domain\InvalidValue;
use App\Shared\Domain\UserId;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Loads the user of a session or a remember-me cookie by our user id, and again on every request, so a user who is
 * gone is logged out.
 *
 * @implements UserProviderInterface<SecurityUser>
 */
final readonly class AccountUserProvider implements UserProviderInterface
{
    public function __construct(private UserQuery $users)
    {
    }

    public function loadUserByIdentifier(string $identifier): SecurityUser
    {
        try {
            $id = UserId::fromString($identifier);
        } catch (InvalidValue) {
            throw new UserNotFoundException(\sprintf('No user %s.', $identifier));
        }

        $user = $this->users->user($id) ?? throw new UserNotFoundException(\sprintf('No user %s.', $identifier));

        return new SecurityUser($id, $user->displayName, $user->loggedOutAt);
    }

    public function refreshUser(UserInterface $user): SecurityUser
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return SecurityUser::class === $class;
    }
}
