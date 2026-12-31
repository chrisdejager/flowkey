import { LibraryReadStatus } from '../api/types';

/**
 * A read the music source stopped because it no longer accepts the DJ's login (error login_required: the DJ removed
 * Flowkey's access in the DJ's Spotify account, or the login expired). Like a 401 not_logged_in
 * (notLoggedInInterceptor), it sends the DJ to the login screen; their next login reads again.
 */
export function waitsForLogin(read: LibraryReadStatus): boolean {
  return read.error === 'login_required';
}
