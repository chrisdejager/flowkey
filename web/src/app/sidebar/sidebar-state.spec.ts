import { TestBed } from '@angular/core/testing';
import { resizeTo } from '../screen.testing';
import { SidebarState } from './sidebar-state';

const KEY = 'flowkey.sidebar-collapsed';

describe('SidebarState', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  /** As after a reload of the page. */
  function anew(): SidebarState {
    TestBed.resetTestingModule();
    return TestBed.inject(SidebarState);
  }

  /** collapsed, over the page, whole */
  const shown = (state: SidebarState): readonly boolean[] => [state.collapsed(), state.over(), state.whole()];

  it('on a wide screen starts whole, collapses to its icons and expands again, and stays that way in this browser', () => {
    const state = anew();
    expect(shown(state)).toEqual([false, false, true]);

    state.toggle();
    expect(shown(state)).toEqual([true, false, false]);
    expect(shown(anew())).toEqual([true, false, false]);

    const later = anew();
    later.toggle();
    expect(shown(later)).toEqual([false, false, true]);
    expect(shown(anew())).toEqual([false, false, true]);
  });

  it('works in a browser that keeps nothing', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    const state = anew();
    expect(shown(state)).toEqual([false, false, true]);

    state.toggle();
    expect(shown(state)).toEqual([true, false, false]);
    state.toggle();
    expect(shown(state)).toEqual([false, false, true]);
  });

  it('takes only its own "collapsed" from the storage', () => {
    localStorage.setItem(KEY, 'something else');

    expect(anew().collapsed()).toBe(false);
  });

  it('on a narrow screen is closed, opens over the page and closes, whether or not it is collapsed on a wide one', () => {
    resizeTo('narrow');
    const state = anew();
    expect(shown(state)).toEqual([false, false, false]);

    state.open();
    expect(shown(state)).toEqual([false, true, true]);
    state.toggle();
    expect(shown(state)).toEqual([false, false, false]);
    state.open();
    state.close();
    expect(shown(state)).toEqual([false, false, false]);
    expect(localStorage.getItem(KEY)).toBeNull();

    localStorage.setItem(KEY, 'true');
    const collapsed = anew();
    collapsed.open();
    expect(shown(collapsed)).toEqual([false, true, true]);
  });

  it('is not over the page any more once the screen is wide, nor when it gets narrow again', () => {
    resizeTo('narrow');
    const state = anew();
    state.open();

    resizeTo('wide');
    expect(shown(state)).toEqual([false, false, true]);
    resizeTo('narrow');
    expect(shown(state)).toEqual([false, false, false]);
  });
});
