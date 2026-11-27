import { TestBed } from '@angular/core/testing';
import { FocusService } from './focus.service';

describe('FocusService', () => {
  let service: FocusService;

  beforeEach(() => {
    service = TestBed.inject(FocusService);
  });

  const hidden = (value: boolean): void => {
    Object.defineProperty(document, 'hidden', { configurable: true, value });
    document.dispatchEvent(new Event('visibilitychange'));
  };

  afterEach(() => {
    delete (document as { hidden?: boolean }).hidden;
  });

  it('starts focused', () => {
    expect(service.focused()).toBe(true);
  });

  it('is not focused after the window blurs, and is again after it focuses', () => {
    window.dispatchEvent(new Event('blur'));
    expect(service.focused()).toBe(false);
    window.dispatchEvent(new Event('focus'));
    expect(service.focused()).toBe(true);
  });

  it('is not focused while the tab is hidden', () => {
    hidden(true);
    expect(service.focused()).toBe(false);
    hidden(false);
    expect(service.focused()).toBe(true);
  });

  it('stops listening when it is destroyed', () => {
    TestBed.resetTestingModule();
    window.dispatchEvent(new Event('blur'));
    expect(service.focused()).toBe(true);
  });

  it('stops listening to focus and visibility when it is destroyed', () => {
    window.dispatchEvent(new Event('blur'));
    TestBed.resetTestingModule();
    window.dispatchEvent(new Event('focus'));
    expect(service.focused()).toBe(false);
    hidden(false);
    expect(service.focused()).toBe(false);
  });
});
