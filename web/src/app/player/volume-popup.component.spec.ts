import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { PlayerDevice, PlayerSnapshot } from '../api/types';
import { PlayerStore } from './player.store';
import { VolumePopupComponent } from './volume-popup.component';

/** The volume button and its slider with the real store: what she sees, and the one request each release sends. */
describe('VolumePopupComponent', () => {
  let fixture: ComponentFixture<VolumePopupComponent>;
  let store: PlayerStore;
  let http: HttpTestingController;

  const laptop: PlayerDevice = { id: 'laptop-1', name: 'Her laptop', kind: 'computer', takesVolume: true, volumePercent: 70 };
  const phone: PlayerDevice = { id: 'phone-2', name: 'Her phone', kind: 'phone', takesVolume: false, volumePercent: null };

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    fixture = TestBed.createComponent(VolumePopupComponent);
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
  const toggle = (): HTMLButtonElement => root().querySelector<HTMLButtonElement>('button')!;
  const popup = (): HTMLElement | null => root().querySelector<HTMLElement>('.pop');
  const slider = (): HTMLInputElement => popup()!.querySelector<HTMLInputElement>('input[type=range]')!;
  const number = (): string => (popup()!.querySelector('.number')?.textContent ?? '').trim();
  const volumeCommand = (): TestRequest => http.expectOne({ method: 'POST', url: '/api/commands/set-volume' });

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.tick();
    await fixture.whenStable();
  }

  /** Spotify names the device it plays on, in its answer to a focus question. */
  async function playsOn(device: PlayerDevice): Promise<void> {
    void store.sync('focus');
    const answer: PlayerSnapshot = { state: 'nothing', positionMs: 0, track: null, playlist: null, device };
    http.expectOne({ method: 'GET', url: '/api/player?reason=focus' }).flush(answer);
    await settle();
  }

  async function opened(device: PlayerDevice = laptop): Promise<void> {
    await playsOn(device);
    toggle().click();
    await settle();
  }

  /** She drags the thumb to that volume: input events only, she has not let go. */
  async function drag(percent: number): Promise<void> {
    slider().value = String(percent);
    slider().dispatchEvent(new Event('input', { bubbles: true }));
    await settle();
  }

  /** She lets go of the thumb where it is. */
  async function release(): Promise<void> {
    slider().dispatchEvent(new Event('change', { bubbles: true }));
    await settle();
  }

  const key = async (name: string): Promise<boolean> => {
    const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });
    slider().dispatchEvent(event);
    await settle();
    return event.defaultPrevented;
  };

  it('is disabled, labelled "Volume", while Spotify named no device', () => {
    expect(popup()).toBeNull();
    expect(toggle().disabled).toBe(true);
    expect(toggle().getAttribute('aria-label')).toBe('Volume');
    expect(toggle().title).toBe('Volume');
    expect(toggle().getAttribute('aria-expanded')).toBe('false');
  });

  it('says the volume of the device it plays on, and opens a slider at it with the number under it, the focus on the slider', async () => {
    await playsOn(laptop);
    expect(toggle().getAttribute('aria-label')).toBe('Volume 70%');
    expect(toggle().title).toBe('Volume 70%');
    expect(toggle().disabled).toBe(false);

    toggle().click();
    await settle();

    expect(toggle().getAttribute('aria-expanded')).toBe('true');
    expect(popup()!.id).toMatch(/^volume-\d+$/);
    expect(toggle().getAttribute('aria-controls')).toBe(popup()!.id);
    expect(slider().value).toBe('70');
    expect(slider().min).toBe('0');
    expect(slider().max).toBe('100');
    expect(slider().getAttribute('aria-label')).toBe('Volume');
    expect(number()).toBe('70');
    expect(document.activeElement).toBe(slider());
  });

  it('sends nothing while she drags, the number follows her hand; one request when she lets go, then the button says it', async () => {
    await opened();

    await drag(55);
    await drag(40);
    expect(number()).toBe('40');
    http.expectNone({ method: 'POST', url: '/api/commands/set-volume' });

    await release();
    const request = volumeCommand();
    expect(request.request.body).toEqual({ percent: 40 });
    request.flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(slider().value).toBe('40');
    expect(number()).toBe('40');
    expect(toggle().getAttribute('aria-label')).toBe('Volume 40%');
    expect(popup()).not.toBeNull();
  });

  it('goes back to the device\'s volume when Spotify refuses it', async () => {
    await opened();
    await drag(40);
    await release();

    volumeCommand().flush({ error: 'volume_not_allowed', requestId: 'req-5' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(slider().value).toBe('70');
    expect(number()).toBe('70');
    expect(toggle().getAttribute('aria-label')).toBe('Volume 70%');
    expect(store.error()).toMatchObject({ code: 'volume_not_allowed' });
  });

  it('moves to a volume a newer answer names, but not while she drags', async () => {
    await opened();

    await playsOn({ ...laptop, volumePercent: 30 });
    expect(slider().value).toBe('30');
    expect(number()).toBe('30');

    await drag(80);
    await playsOn({ ...laptop, volumePercent: 10 });
    expect(slider().value).toBe('80');
    expect(number()).toBe('80');
    await release();
    volumeCommand().flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    expect(slider().value).toBe('80');
  });

  it('is greyed and disabled on a device that sets its own volume, titled so', async () => {
    await playsOn(phone);

    expect(toggle().disabled).toBe(true);
    expect(toggle().title).toBe('This device sets its own volume');
    expect(toggle().getAttribute('aria-label')).toBe('This device sets its own volume');
  });

  it('closes when the device it plays on comes to set its own volume', async () => {
    await opened();

    await playsOn(phone);

    expect(popup()).toBeNull();
  });

  it('closes with the button, on Escape with the focus back on the button, on Tab, and on a click outside', async () => {
    await opened();
    toggle().click();
    await settle();
    expect(popup()).toBeNull();
    expect(toggle().getAttribute('aria-expanded')).toBe('false');

    toggle().click();
    await settle();
    expect(await key('Escape')).toBe(true);
    expect(popup()).toBeNull();
    expect(document.activeElement).toBe(toggle());

    toggle().click();
    await settle();
    expect(await key('Tab')).toBe(false);
    expect(popup()).toBeNull();

    toggle().click();
    await settle();
    expect(await key('ArrowUp')).toBe(false);
    popup()!.click();
    await settle();
    expect(popup()).not.toBeNull();
    document.body.click();
    await settle();
    expect(popup()).toBeNull();
    expect(document.activeElement).not.toBe(toggle());
  });

  it('is disabled with the frozen bar, and an open slider closes', async () => {
    await opened();

    fixture.componentRef.setInput('disabled', true);
    await settle();

    expect(popup()).toBeNull();
    expect(toggle().disabled).toBe(true);
    expect(toggle().getAttribute('aria-label')).toBe('Volume 70%');
  });
});
