<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\UserId;

/**
 * Who this request or library read is for. Set once from the outside (the session by ActingUserSubscriber, the run by
 * ReadLibraryHandler) and read by the ports that act for her, so no handler passes a user around by hand.
 */
final class ActingUser
{
    private ?UserId $user = null;

    public function actAs(UserId $user): void
    {
        $this->user = $user;
    }

    public function forget(): void
    {
        $this->user = null;
    }

    /** @throws NotLoggedIn */
    public function id(): UserId
    {
        return $this->user ?? throw new NotLoggedIn();
    }
}
