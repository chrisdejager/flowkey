import { LibraryReadStatus } from '../api/types';

/**
 * A read the music source stopped because it no longer accepts her login (error login_required: she removed
 * Flowkey's access in her Spotify account, or the login expired). Like a 401 not_logged_in (notLoggedInInterceptor),
 * it sends her to the login screen; her next login reads again.
 */
export function waitsForLogin(read: LibraryReadStatus): boolean {
  return read.error === 'login_required';
}
