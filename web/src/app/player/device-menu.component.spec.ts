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
  /** The popup above the button: "Play on", then a status while there is no list, or the list as the `menu`. */
  const popup = (): HTMLElement | null => root().querySelector<HTMLElement>('.menu');
  const menu = (): HTMLElement | null => root().querySelector<HTMLElement>('[role=menu]');
  const status = (): string => text(popup()!.querySelector('[role=status]'));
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
    popup()!.dispatchEvent(event);
    await settle();
    return event.defaultPrevented;
  };

  it('is closed, labelled to choose a device while Spotify named none', () => {
    expect(popup()).toBeNull();
    expect(toggle().getAttribute('aria-label')).toBe('Choose a device to play on');
    expect(toggle().title).toBe('Choose a device to play on');
    expect(toggle().getAttribute('aria-expanded')).toBe('false');
    expect(toggle().querySelector('svg')?.getAttribute('data-kind')).toBe('none');
  });

  it('asks Spotify once when it opens, "Asking Spotify…" until the answer, with the focus in the menu', async () => {
    toggle().click();
    await settle();

    expect(toggle().getAttribute('aria-expanded')).toBe('true');
    expect(text(popup()!.querySelector('.head'))).toBe('Play on');
    expect(status()).toBe('Asking Spotify…');
    expect(menu()).toBeNull();
    expect(document.activeElement).toBe(popup());
    devicesQuestion().flush([laptop, phone, tv]);
    await settle();

    expect(menu()!.getAttribute('aria-label')).toBe('Play on');
    expect(popup()!.querySelector('[role=status]')).toBeNull();
    expect(items().map((button) => text(button))).toEqual(['Her laptop✓', 'Her phone', 'Living room TV takes no commands']);
  });

  it('checks the device it plays on and greys one that takes no commands, still reachable so it is announced; each shows its kind', async () => {
    await opened([laptop, phone, tv, speaker]);

    expect(items().map((button) => button.getAttribute('aria-checked'))).toEqual(['true', 'false', 'false', 'false']);
    expect(item('Her laptop').classList.contains('on')).toBe(true);
    expect(item('Her phone').classList.contains('on')).toBe(false);
    expect(items().map((button) => button.getAttribute('aria-disabled'))).toEqual([null, null, 'true', null]);
    expect(items().some((button) => button.disabled)).toBe(false);
    expect(items().map((button) => button.querySelector('svg')?.getAttribute('data-kind'))).toEqual(['computer', 'phone', 'tv', 'speaker']);
  });

  it('asks again at every opening, and closes when the button is clicked again', async () => {
    await opened();
    toggle().click();
    await settle();
    expect(popup()).toBeNull();
    expect(document.activeElement).toBe(toggle());

    await opened([phone]);

    expect(items().map((button) => text(button))).toEqual(['Her phone']);
  });

  it('says to open Spotify when no device is there', async () => {
    await opened([]);

    expect(status()).toBe('No Spotify app is open. Open Spotify on a device, then try again.');
    expect(menu()).toBeNull();
  });

  it('says when her devices could not be asked', async () => {
    toggle().click();
    await settle();
    devicesQuestion().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });
    await settle();

    expect(status()).toBe('Could not ask Spotify for your devices.');
    expect(menu()).toBeNull();
  });

  it('moves what plays to the device she chooses, closes, and the button shows it', async () => {
    await opened();

    item('Her phone').click();
    await settle();
    const request = http.expectOne({ method: 'POST', url: '/api/commands/play-on' });
    expect(request.request.body).toEqual({ deviceId: 'phone-2' });
    request.flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(popup()).toBeNull();
    expect(document.activeElement).toBe(toggle());
    expect(toggle().getAttribute('aria-label')).toBe('Play on: Her phone');
    expect(toggle().querySelector('svg')?.getAttribute('data-kind')).toBe('phone');
  });

  it('sends nothing for the device it plays on already, and closes', async () => {
    await opened();

    item('Her laptop').click();
    await settle();

    expect(popup()).toBeNull();
    http.expectNone({ method: 'POST', url: '/api/commands/play-on' });
  });

  it('does nothing for a device that takes no commands: the menu stays open', async () => {
    await opened();

    item('Living room TV').click();
    await settle();

    expect(popup()).not.toBeNull();
    http.expectNone({ method: 'POST', url: '/api/commands/play-on' });
  });

  it('closes on Escape with the focus back on the button, on Tab, and on a click outside', async () => {
    await opened();
    expect(await key('Escape')).toBe(true);
    expect(popup()).toBeNull();
    expect(document.activeElement).toBe(toggle());

    await opened();
    expect(await key('Tab')).toBe(false);
    expect(popup()).toBeNull();
    expect(document.activeElement).not.toBe(toggle());

    await opened();
    popup()!.click();
    await settle();
    expect(popup()).not.toBeNull();
    document.body.click();
    await settle();
    expect(popup()).toBeNull();
    expect(document.activeElement).not.toBe(toggle());
  });

  it('moves with the arrows between every device, round, also one that takes no commands', async () => {
    await opened([laptop, tv, phone]);

    expect(await key('ArrowDown')).toBe(true);
    expect(document.activeElement).toBe(item('Her laptop'));
    await key('ArrowDown');
    expect(document.activeElement).toBe(item('Living room TV'));
    await key('ArrowDown');
    expect(document.activeElement).toBe(item('Her phone'));
    await key('ArrowDown');
    expect(document.activeElement).toBe(item('Her laptop'));
    expect(await key('ArrowUp')).toBe(true);
    expect(document.activeElement).toBe(item('Her phone'));
    await key('ArrowUp');
    expect(document.activeElement).toBe(item('Living room TV'));
    expect(await key('Enter')).toBe(false);
    expect(popup()).not.toBeNull();
  });

  it('goes to the last device with ArrowUp from the menu itself, to the first with ArrowDown', async () => {
    await opened([laptop, tv, phone, speaker]);
    expect(document.activeElement).toBe(popup());

    await key('ArrowUp');

    expect(document.activeElement).toBe(item('Studio speaker'));
  });

  it('moves nowhere with the arrows while there is no list', async () => {
    toggle().click();
    await settle();

    expect(await key('ArrowDown')).toBe(true);
    expect(document.activeElement).toBe(popup());
    devicesQuestion().flush([]);
  });

  it('is disabled with the frozen bar, and an open menu closes', async () => {
    await opened();

    fixture.componentRef.setInput('disabled', true);
    await settle();

    expect(popup()).toBeNull();
    expect(toggle().disabled).toBe(true);
    expect(store.devices()).toEqual([laptop, phone, tv]);
  });
});
