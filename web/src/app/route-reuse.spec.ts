import { ActivatedRouteSnapshot, Params, Route } from '@angular/router';
import { ParamsRouteReuseStrategy } from './route-reuse';

describe('ParamsRouteReuseStrategy', () => {
  const strategy = new ParamsRouteReuseStrategy();
  const set: Route = { path: 'set/:playlistId/:mode' };
  const snapshot = (routeConfig: Route | null, params: Params): ActivatedRouteSnapshot => ({ routeConfig, params }) as ActivatedRouteSnapshot;

  it('keeps a screen whose route and parameters stay', () => {
    expect(strategy.shouldReuseRoute(snapshot(set, { playlistId: 'p-1', mode: 'a' }), snapshot(set, { playlistId: 'p-1', mode: 'a' }))).toBe(true);
    expect(strategy.shouldReuseRoute(snapshot(null, {}), snapshot(null, {}))).toBe(true);
  });

  it('makes a new screen when any parameter changes', () => {
    expect(strategy.shouldReuseRoute(snapshot(set, { playlistId: 'p-2', mode: 'a' }), snapshot(set, { playlistId: 'p-1', mode: 'a' }))).toBe(false);
    expect(strategy.shouldReuseRoute(snapshot(set, { playlistId: 'p-1', mode: 'b' }), snapshot(set, { playlistId: 'p-1', mode: 'a' }))).toBe(false);
  });

  it('makes a new screen for another route, as Angular does', () => {
    expect(strategy.shouldReuseRoute(snapshot({ path: 'labels' }, {}), snapshot(set, {}))).toBe(false);
  });
});
