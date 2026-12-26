import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ListedDevice } from '../api/types';
import { DeviceMenuComponent } from './device-menu.component';
import { PlayerStore } from './player.store';

/** The device button and its menu with the real store: what she sees, and the one request each opening sends. */
describe('DeviceMenuComponent', () => {
  let fixture: ComponentFixture<DeviceMenuComponent>;
  let store: PlayerStore;
  let http: HttpTestingController;

  const laptop: ListedDevice = { id: 'laptop-1', name: 'Her laptop', kind: 'computer', takesVolume: true, volumePercent: 70, active: true, takesCommands: true };
  const phone: ListedDevice = { id: 'phone-2', name: 'Her phone', kind: 'phone', takesVolume: false, volumePercent: null, active: false, takesCommands: true };
  const tv: ListedDevice = { id: 'tv-3', name: 'Living room TV', kind: 'tv', takesVolume: false, volumePercent: null, active: false, takesCommands: false };
  const speaker: ListedDevice = { id: 'sp-4', name: 'Studio speaker', kind: 'speaker', takesVolume: true, volumePercent: 40, active: false, takesCommands: true };

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    fixture = TestBed.createComponent(DeviceMenuComponent);
    store = TestBed.inject(PlayerStore);
    http = TestBed.inject(HttpTestingController);
    document.body.appendChild(fixture.nativeElement as HTMLElement);
    await settle();
  });

  afterEach(() => {
    (fixture.nativeElement as HTMLElement).remove();
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const toggle = (): HTMLButtonElement => root().querySelector<HTMLButtonElement>('button[aria-haspopup=menu]')!;
  const menu = (): HTMLElement | null => root().querySelector<HTMLElement>('[role=menu]');
  const items = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('[role=menuitemradio]'));
  const item = (name: string): HTMLButtonElement => items().find((button) => button.querySelector('.name')?.textContent === name)!;
  const text = (element: Element | null): string => (element?.textContent ?? '').replace(/\s+/g, ' ').trim();
  const devicesQuestion = (): TestRequest => http.expectOne({ method: 'GET', url: '/api/player/devices' });

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.tick();
    await fixture.whenStable();
  }

  async function opened(devices: readonly ListedDevice[] = [laptop, phone, tv]): Promise<void> {
    toggle().click();
    await settle();
    devicesQuestion().flush(devices);
    await settle();
  }

  /** Presses a key in the menu; true when the menu kept the browser from its own reaction to it. */
  const key = async (name: string): Promise<boolean> => {
    const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });
    menu()!.dispatchEvent(event);
    await settle();
    return event.defaultPrevented;
  };

  it('is closed, labelled to choose a device while Spotify named none', () => {
    expect(menu()).toBeNull();
    expect(toggle().getAttribute('aria-label')).toBe('Choose a device to play on');
    expect(toggle().title).toBe('Choose a device to play on');
    expect(toggle().getAttribute('aria-expanded')).toBe('false');
    expect(toggle().querySelector('svg')?.getAttribute('data-kind')).toBe('none');
  });

  it('asks Spotify once when it opens, "Asking Spotify…" until the answer, with the focus in the menu', async () => {
    toggle().click();
    await settle();

    expect(toggle().getAttribute('aria-expanded')).toBe('true');
    expect(text(menu()!.querySelector('.head'))).toBe('Play on');
    expect(text(menu()!.querySelector('.note'))).toBe('Asking Spotify…');
    expect(document.activeElement).toBe(menu());
    devicesQuestion().flush([laptop, phone, tv]);
    await settle();

    expect(items().map((button) => text(button))).toEqual(['Her laptop✓', 'Her phone', 'Living room TV takes no commands']);
  });

  it('checks the device it plays on and greys one that takes no commands; each shows its kind', async () => {
    await opened([laptop, phone, tv, speaker]);

    expect(items().map((button) => button.getAttribute('aria-checked'))).toEqual(['true', 'false', 'false', 'false']);
    expect(item('Her laptop').classList.contains('on')).toBe(true);
    expect(item('Her phone').classList.contains('on')).toBe(false);
    expect(items().map((button) => button.disabled)).toEqual([false, false, true, false]);
    expect(items().map((button) => button.querySelector('svg')?.getAttribute('data-kind'))).toEqual(['computer', 'phone', 'tv', 'speaker']);
  });

  it('asks again at every opening, and closes when the button is clicked again', async () => {
    await opened();
    toggle().click();
    await settle();
    expect(menu()).toBeNull();
    expect(document.activeElement).toBe(toggle());

    await opened([phone]);

    expect(items().map((button) => text(button))).toEqual(['Her phone']);
  });

  it('says to open Spotify when no device is there', async () => {
    await opened([]);

    expect(text(menu()!.querySelector('.note'))).toBe('No Spotify app is open. Open Spotify on a device, then try again.');
    expect(items()).toEqual([]);
  });

  it('says when her devices could not be asked', async () => {
    toggle().click();
    await settle();
    devicesQuestion().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });
    await settle();

    expect(text(menu()!.querySelector('.note'))).toBe('Could not ask Spotify for your devices.');
  });

  it('moves what plays to the device she chooses, closes, and the button shows it', async () => {
    await opened();

    item('Her phone').click();
    await settle();
    const request = http.expectOne({ method: 'POST', url: '/api/commands/play-on' });
    expect(request.request.body).toEqual({ deviceId: 'phone-2' });
    request.flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(menu()).toBeNull();
    expect(document.activeElement).toBe(toggle());
    expect(toggle().getAttribute('aria-label')).toBe('Play on: Her phone');
    expect(toggle().querySelector('svg')?.getAttribute('data-kind')).toBe('phone');
  });

  it('sends nothing for the device it plays on already, and closes', async () => {
    await opened();

    item('Her laptop').click();
    await settle();

    expect(menu()).toBeNull();
    http.expectNone({ method: 'POST', url: '/api/commands/play-on' });
  });

  it('closes on Escape with the focus back on the button, on Tab, and on a click outside', async () => {
    await opened();
    expect(await key('Escape')).toBe(true);
    expect(menu()).toBeNull();
    expect(document.activeElement).toBe(toggle());

    await opened();
    expect(await key('Tab')).toBe(false);
    expect(menu()).toBeNull();
    expect(document.activeElement).not.toBe(toggle());

    await opened();
    menu()!.click();
    await settle();
    expect(menu()).not.toBeNull();
    document.body.click();
    await settle();
    expect(menu()).toBeNull();
    expect(document.activeElement).not.toBe(toggle());
  });

  it('moves with the arrows between the devices that take commands, round', async () => {
    await opened([laptop, tv, phone, speaker]);

    expect(await key('ArrowDown')).toBe(true);
    expect(document.activeElement).toBe(item('Her laptop'));
    await key('ArrowDown');
    expect(document.activeElement).toBe(item('Her phone'));
    await key('ArrowDown');
    expect(document.activeElement).toBe(item('Studio speaker'));
    await key('ArrowDown');
    expect(document.activeElement).toBe(item('Her laptop'));
    expect(await key('ArrowUp')).toBe(true);
    expect(document.activeElement).toBe(item('Studio speaker'));
    await key('ArrowUp');
    expect(document.activeElement).toBe(item('Her phone'));
    expect(await key('Enter')).toBe(false);
    expect(menu()).not.toBeNull();
  });

  it('is disabled with the frozen bar, and an open menu closes', async () => {
    await opened();

    fixture.componentRef.setInput('disabled', true);
    await settle();

    expect(menu()).toBeNull();
    expect(toggle().disabled).toBe(true);
    expect(store.devices()).toEqual([laptop, phone, tv]);
  });
});
