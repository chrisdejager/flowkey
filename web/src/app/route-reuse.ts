import { ActivatedRouteSnapshot, BaseRouteReuseStrategy } from '@angular/router';

/**
 * Angular keeps a screen when only its path parameters change (/set/p-1 → /set/p-2: the player bar's "from <playlist>")
 * and hands it the new ones; Flowkey's screens open what their parameters name once, so another playlist gets a new
 * screen, with a new SetStore. A change of query parameters only (?select=) keeps the screen, which reads them.
 */
export class ParamsRouteReuseStrategy extends BaseRouteReuseStrategy {
  override shouldReuseRoute(future: ActivatedRouteSnapshot, current: ActivatedRouteSnapshot): boolean {
    // The same route has the same parameter names.
    return super.shouldReuseRoute(future, current) && Object.keys(future.params).every((name) => future.params[name] === current.params[name]);
  }
}
