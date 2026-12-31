import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { SessionStore } from './session.store';

/**
 * Every screen but login: nobody logged in → /login. Once the DJ is known it lets the DJ through without asking again,
 * also while the DJ's first library read runs (the sidebar follows it and fills as it goes on). A failure other than
 * 401 lets the DJ through too: the screen's own requests then show it, with their request id.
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
