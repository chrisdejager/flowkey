import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { SessionStore } from './session.store';

/**
 * Every screen but login and reading: nobody logged in → /login; her library not read once yet → /reading. Once she
 * is known with a ready library it lets her through without asking again; the reading screen loads her anew when
 * the read is done. A failure other than 401 lets her through too: the screen's own requests then show it, with
 * their request id.
 */
export const sessionGuard: CanActivateFn = async () => {
  const session = inject(SessionStore);
  const router = inject(Router);
  if (session.me()?.library === 'ready') {
    return true;
  }
  const me = await session.load().catch(() => undefined);
  if (me === undefined) {
    return true;
  }
  if (me === null) {
    return router.parseUrl('/login');
  }
  return me.library === 'reading' ? router.parseUrl('/reading') : true;
};
