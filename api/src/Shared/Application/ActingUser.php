<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\UserId;

/**
 * Who this request or library read is for. Set once from the outside (the session by ActingUserSubscriber, the run by
 * ReadLibraryHandler) and read by the ports that act for the DJ, so no handler passes a user around by hand. It also
 * says whether the calls made now belong to a library read (actAsLibraryRead): only those count against the reads'
 * daily ceiling (Shared\Infrastructure\CallBudget); the DJ's own actions never do.
 */
final class ActingUser
{
    private ?UserId $user = null;
    private bool $libraryRead = false;

    public function actAs(UserId $user): void
    {
        $this->user = $user;
        $this->libraryRead = false;
    }

    /** A library read acts for the DJ: until forget(), the source's calls are the read's. */
    public function actAsLibraryRead(UserId $user): void
    {
        $this->user = $user;
        $this->libraryRead = true;
    }

    public function forget(): void
    {
        $this->user = null;
        $this->libraryRead = false;
    }

    /** @throws NotLoggedIn */
    public function id(): UserId
    {
        return $this->user ?? throw new NotLoggedIn();
    }

    public function readsLibrary(): bool
    {
        return $this->libraryRead;
    }
}
