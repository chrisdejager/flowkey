import { TestBed } from '@angular/core/testing';
import { Screen } from './screen';
import { resizeTo } from './screen.testing';

describe('Screen', () => {
  it('knows whether the window is narrow at the start', () => {
    expect(TestBed.inject(Screen).narrow()).toBe(false);

    TestBed.resetTestingModule();
    resizeTo('narrow');
    expect(TestBed.inject(Screen).narrow()).toBe(true);
  });

  it('follows the window: a tablet that is turned, a window that is resized', () => {
    const screen = TestBed.inject(Screen);

    resizeTo('narrow');
    expect(screen.narrow()).toBe(true);
    resizeTo('wide');
    expect(screen.narrow()).toBe(false);
  });
});
