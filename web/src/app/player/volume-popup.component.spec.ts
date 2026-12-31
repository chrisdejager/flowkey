import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { PlayerDevice, PlayerSnapshot } from '../api/types';
import { PlayerStore } from './player.store';
import { VolumePopupComponent } from './volume-popup.component';

/** The volume button and its slider with the real store: what the DJ sees, and the one request each release sends. */
describe('VolumePopupComponent', () => {
  let fixture: ComponentFixture<VolumePopupComponent>;
  let store: PlayerStore;
  let http: HttpTestingController;

  const laptop: PlayerDevice = { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 };
  const phone: PlayerDevice = { id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null };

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
  const note = (): string => (popup()!.querySelector('.note')?.textContent ?? '').trim();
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

  /** The DJ drags the thumb to that volume: input events only, the DJ has not let go. */
  async function drag(percent: number): Promise<void> {
    slider().value = String(percent);
    slider().dispatchEvent(new Event('input', { bubbles: true }));
    await settle();
  }

  /** The DJ lets go of the thumb where it is. */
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

  it('sends nothing while the DJ drags, the number follows their hand; one request when the DJ lets go, then the button says it', async () => {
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

    volumeCommand().flush({ error: 'no_active_device', requestId: 'req-5' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(slider().value).toBe('70');
    expect(number()).toBe('70');
    expect(toggle().getAttribute('aria-label')).toBe('Volume 70%');
    expect(store.error()).toMatchObject({ code: 'no_active_device' });
  });

  it('closes, greyed and disabled at once, when Spotify says the device sets its own volume', async () => {
    await opened();
    await drag(40);
    await release();

    volumeCommand().flush({ error: 'volume_not_allowed', requestId: 'req-5' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(popup()).toBeNull();
    expect(toggle().classList).toContain('own');
    expect(toggle().title).toBe('This device sets its own volume');
  });

  it('keeps the thumb where their presses put it while they go one after another, and sends the last once the first is answered', async () => {
    await opened();
    for (const percent of [71, 72, 73, 74, 75]) {
      await drag(percent);
      await release();
    }
    const first = volumeCommand();
    expect(first.request.body).toEqual({ percent: 71 });
    expect(slider().value).toBe('75');

    first.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    expect(slider().value).toBe('75');
    expect(number()).toBe('75');
    const last = volumeCommand();
    expect(last.request.body).toEqual({ percent: 75 });
    last.flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(slider().value).toBe('75');
    expect(toggle().getAttribute('aria-label')).toBe('Volume 75%');
  });

  it('keeps the thumb where the DJ drags it on after the DJ let go, while the volume the DJ let go of is on its way', async () => {
    await opened();
    await drag(40);
    await release();
    await drag(50);

    volumeCommand().flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(slider().value).toBe('50');
    expect(toggle().getAttribute('aria-label')).toBe('Volume 40%');
  });

  it('forgets where the DJ dragged when it closes before the DJ let go: it opens again at the device\'s volume', async () => {
    const closers: Record<string, () => Promise<unknown>> = {
      Escape: () => key('Escape'),
      Tab: () => key('Tab'),
      'the button': async () => {
        toggle().click();
        await settle();
      },
      'a click outside': async () => {
        document.body.click();
        await settle();
      },
    };
    await playsOn(laptop);
    for (const [name, close] of Object.entries(closers)) {
      toggle().click();
      await settle();
      await drag(30);
      await close();
      expect(popup(), name).toBeNull();
      toggle().click();
      await settle();
      expect(slider().value, name).toBe('70');
      toggle().click();
      await settle();
    }

    toggle().click();
    await settle();
    await drag(30);
    fixture.componentRef.setInput('disabled', true);
    await settle();
    fixture.componentRef.setInput('disabled', false);
    await settle();
    toggle().click();
    await settle();
    expect(slider().value).toBe('70');
  });

  it('keeps the volume the DJ let go of when it closes while that volume is on its way', async () => {
    await opened();
    await drag(40);
    await release();
    await key('Escape');

    toggle().click();
    await settle();
    expect(slider().value).toBe('40');
    volumeCommand().flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(slider().value).toBe('40');
    expect(toggle().getAttribute('aria-label')).toBe('Volume 40%');
  });

  it('moves to a volume a newer answer names, but not while the DJ drags', async () => {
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

  it('is greyed on a device that sets its own volume, titled so, and a tap says so: change it on the device', async () => {
    await playsOn(phone);

    expect(toggle().classList).toContain('own');
    expect(toggle().disabled).toBe(false);
    expect(toggle().title).toBe('This device sets its own volume');
    expect(toggle().getAttribute('aria-label')).toBe('This device sets its own volume');

    toggle().click();
    await settle();

    expect(note()).toBe('This device sets its own volume. Change it on the device.');
    expect(popup()!.querySelector('input')).toBeNull();
    expect(toggle().getAttribute('aria-expanded')).toBe('true');
    expect(document.activeElement).toBe(popup());
  });

  it('closes the note with the button, on Escape with the focus back on the button, and on a click outside', async () => {
    await opened(phone);
    toggle().click();
    await settle();
    expect(popup()).toBeNull();

    toggle().click();
    await settle();
    popup()!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    await settle();
    expect(popup()).toBeNull();
    expect(document.activeElement).toBe(toggle());

    toggle().click();
    await settle();
    document.body.click();
    await settle();
    expect(popup()).toBeNull();
  });

  it('closes when the device it plays on comes to set its own volume, or to take one', async () => {
    await opened();
    await playsOn(phone);
    expect(popup()).toBeNull();

    toggle().click();
    await settle();
    await playsOn(laptop);
    expect(popup()).toBeNull();
  });

  it('leaves the focus on the button when the device comes to set its own volume: the button still answers; disabled, it says the focus is lost', async () => {
    let lost = 0;
    fixture.componentInstance.focusLost.subscribe(() => lost++);
    await playsOn(laptop);
    toggle().focus();

    await playsOn(phone);
    expect(document.activeElement).toBe(toggle());
    expect(lost).toBe(0);

    fixture.componentRef.setInput('disabled', true);
    await settle();
    expect(lost).toBe(1);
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
