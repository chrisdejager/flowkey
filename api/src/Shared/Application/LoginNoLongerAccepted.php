<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * The music source no longer accepts the DJ's login: it refused the refresh of their access token, or refused the token
 * itself (Spotify's 401) and then its refresh too. The DJ was logged in, so it is no programming error: the API answers
 * 401 not_logged_in as for any NotLoggedIn, and a library read ends as login_required (ReadLibraryHandler).
 */
final class LoginNoLongerAccepted extends NotLoggedIn
{
}
