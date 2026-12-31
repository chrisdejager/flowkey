<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/** What started a library read. */
enum ReadTrigger: string
{
    /** The DJ's first login: the DJ works meanwhile, the sidebar fills as it goes on. */
    case FirstLogin = 'first_login';
    /** "Refresh" in the sidebar: the DJ keeps working meanwhile. */
    case Refresh = 'refresh';
}
