import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { SessionStore } from './session.store';

/**
 * Every screen but login: nobody logged in → /login. Once she is known it lets her through without asking again, also
 * while her first library read runs (the header follows it and the picker fills as it goes on). A failure other than
 * 401 lets her through too: the screen's own requests then show it, with their request id.
 */
export const sessionGuard: CanActivateFn = async () => {
  const session = inject(SessionStore);
  const router = inject(Router);
  if (session.me() !== null) {
    return true;
  }
  const me = await session.load().catch(() => undefined);
  return me === null ? router.parseUrl('/login') : true;
};
