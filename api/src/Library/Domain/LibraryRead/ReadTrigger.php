<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/** What started a library read. */
enum ReadTrigger: string
{
    /** Her first login: she waits on the reading screen until it is done. */
    case FirstLogin = 'first_login';
    /** "Refresh" in the header: she keeps working meanwhile. */
    case Refresh = 'refresh';
}
