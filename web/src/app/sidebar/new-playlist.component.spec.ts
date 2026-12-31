import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { CreatePlaylist } from '../api/types';
import { modalDialogs } from './dialog.testing';
import { NewPlaylistComponent } from './new-playlist.component';

describe('NewPlaylistComponent', () => {
  let fixture: ComponentFixture<NewPlaylistComponent>;
  let http: HttpTestingController;
  let created: number;

  beforeEach(async () => {
    modalDialogs();
    TestBed.configureTestingModule({ providers: [provideRouter([{ path: 'set/:id', children: [] }]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(NewPlaylistComponent);
    created = 0;
    fixture.componentInstance.created.subscribe(() => created++);
    await fixture.whenStable();
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const words = (element: Element | null): string => element?.textContent.replace(/\s+/g, ' ').trim() ?? '';
  const button = (name: string): HTMLButtonElement => Array.from(root().querySelectorAll('button')).find((each) => words(each) === name)!;
  const dialog = (): HTMLDialogElement => root().querySelector('dialog')!;
  const field = (): HTMLInputElement => root().querySelector('input')!;
  const making = (): string => words(root().querySelector('[role=status]'));
  const alerts = (): string[] => Array.from(root().querySelectorAll('dialog [role=alert]'), words);
  const alert = (): string => alerts().join(' | ');
  const missed = (): string => words(root().querySelector('app-missed-playlist [role=alert] p'));

  async function settle(ms = 0): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, ms));
    await fixture.whenStable();
  }

  /** The playlist is made; the dialog stays a moment, for the second click of a double-click on "Create". */
  async function make(request: TestRequest): Promise<void> {
    request.flush(null);
    await settle(650);
  }

  async function click(name: string): Promise<void> {
    button(name).click();
    await settle();
  }

  async function type(name: string): Promise<void> {
    field().value = name;
    field().dispatchEvent(new Event('input'));
    await settle();
  }

  async function submit(): Promise<void> {
    root().querySelector('form')!.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    await settle();
  }

  const sent = (): TestRequest => http.expectOne({ method: 'POST', url: '/api/commands/create-playlist' });
  const idOf = (request: TestRequest): string => (request.request.body as CreatePlaylist).playlistId;

  async function refuse(request: TestRequest, status: number, error: string, more: object = {}): Promise<void> {
    request.flush({ error, requestId: 'r-1', ...more }, { status, statusText: 'Refused' });
    await settle();
  }

  it('opens a dialog that asks for a name only and says the playlist is public', async () => {
    expect(dialog().open).toBe(false);

    await click('New playlist');

    expect(dialog().open).toBe(true);
    expect(words(root().querySelector(`#${dialog().getAttribute('aria-labelledby')!}`))).toBe('New playlist');
    const note = words(root().querySelector(`#${dialog().getAttribute('aria-describedby')!}`));
    expect(note).toBe('Starts empty and is created in your Spotify right away. New playlists are public on Spotify; you can make them private there.');
    expect(root().querySelectorAll('input')).toHaveLength(1);
    expect(words(field().closest('label'))).toBe('Name');
    expect(field().maxLength).toBe(100);
    expect(field().hasAttribute('autofocus')).toBe(true);
    expect(button('New playlist').getAttribute('aria-haspopup')).toBe('dialog');
  });

  it('creates the playlist, closes and opens it', async () => {
    await click('New playlist');
    await type('  Friday 9.1.2027 ');
    await submit();

    const request = sent();
    expect(request.request.body).toEqual({ playlistId: expect.stringMatching(/^[0-9a-f-]{36}$/) as string, name: 'Friday 9.1.2027' });
    expect(words(root().querySelector('button[type=submit]'))).toBe('Creating…');
    expect(field().readOnly).toBe(true);
    expect(dialog().open).toBe(true);
    expect(created).toBe(0);
    request.flush(null);
    await settle();
    expect(created).toBe(1);
    expect(dialog().open).toBe(true); // for the second click of a double-click
    await settle(650);

    expect(dialog().open).toBe(false);
    expect(created).toBe(1);
    expect(TestBed.inject(Router).url).toBe(`/set/${idOf(request)}`);
  });

  it('a second submit while the playlist is being made sends nothing', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    await submit();

    sent().flush(null);
    await settle();
    await submit(); // the second click of a double-click, after a quick answer
    await settle(650);
    expect(created).toBe(1);
  });

  it('after an answer that never came the DJ tries again with the same id, also under another name', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    const first = sent();
    first.flush('<html>', { status: 504, statusText: 'Gateway Timeout', headers: { 'X-Request-Id': 'r-9' } });
    await settle();

    expect(alert()).toBe('Something went wrong. The playlist may already be in Spotify: look there before you try again. Request id: r-9');
    expect(dialog().open).toBe(true);
    expect(field().value).toBe('Friday');
    expect(field().readOnly).toBe(false);
    expect(words(root().querySelector('button[type=submit]'))).toBe('Create');

    await type('Saturday');
    await submit();
    const second = sent();
    expect(alert()).toBe('');
    expect(second.request.body).toEqual({ playlistId: idOf(first), name: 'Saturday' });
    await make(second);
    expect(TestBed.inject(Router).url).toBe(`/set/${idOf(first)}`);
  });

  it('opened again it starts empty, for another playlist', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    const first = sent();
    await refuse(first, 409, 'change_refused');
    await click('Cancel');
    expect(dialog().open).toBe(false);

    await click('New playlist');
    expect(field().value).toBe('');
    expect(alert()).toBe('');
    await type('Friday');
    await submit();
    const second = sent();
    expect(idOf(second)).not.toBe(idOf(first));
  });

  it('a name of only spaces is refused without asking', async () => {
    await click('New playlist');
    await type('   ');
    await submit();

    expect(alert()).toBe('A playlist name has 1 to 100 characters.');
    expect(field().getAttribute('aria-invalid')).toBe('true');
    http.expectNone(() => true);
  });

  it.each([
    [400, 'invalid_playlist_name', {}, 'A playlist name has 1 to 100 characters. Request id: r-1'],
    [409, 'change_refused', {}, 'Spotify refused to create the playlist. Request id: r-1'],
    [415, 'unsupported_media_type', {}, 'Could not create the playlist. Try again. Request id: r-1'],
    // Spotify may have made it before it, or our own index, failed: another try could make a second one.
    [503, 'source_unavailable', {}, 'Spotify is busy. The playlist may already be there: look in Spotify before you try again. Request id: r-1'],
    [500, 'internal_error', {}, 'Something went wrong. The playlist may already be in Spotify: look there before you try again. Request id: r-1'],
  ])('says in the dialog why it failed (%i %s) and keeps what the DJ typed', async (status, error, more, message) => {
    await click('New playlist');
    await type('Friday');
    await submit();
    await refuse(sent(), status, error, more);

    expect(alert()).toBe(message);
    expect(field().value).toBe('Friday');
    expect(field().getAttribute('aria-invalid')).toBe(error === 'invalid_playlist_name' ? 'true' : null);
    expect(created).toBe(0);
  });

  it('without any answer it may have been made too', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    sent().error(new ProgressEvent('error'));
    await settle();

    expect(alert()).toBe('Something went wrong. The playlist may already be in Spotify: look there before you try again.');
  });

  it('sends a pasted tab or other control character as a space', async () => {
    await click('New playlist');
    await type('\tFriday\t9.1.2027\u0000\u0085');
    await submit();
    const request = sent();
    expect((request.request.body as CreatePlaylist).name).toBe('Friday 9.1.2027');
    await make(request);
  });

  it('a name of only control characters is refused without asking', async () => {
    await click('New playlist');
    await type('\t\u0000');
    await submit();

    expect(alert()).toBe('A playlist name has 1 to 100 characters.');
    http.expectNone(() => true);
  });

  it('while the playlist is being made the DJ can close the dialog, not cancel', async () => {
    await click('New playlist');
    expect(making()).toBe('');
    expect(button('Cancel')).toBeDefined();
    await type('Friday');
    await submit();

    expect(making()).toBe('The playlist is still being made. You can close this: it will show in your list.');
    expect(button('Cancel')).toBeUndefined();
    expect(button('Close')).toBeDefined();

    await refuse(sent(), 409, 'change_refused');
    expect(making()).toBe('');
    expect(button('Close')).toBeUndefined();
    expect(button('Cancel')).toBeDefined();
  });

  it('says until when Spotify limits Flowkey', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    await refuse(sent(), 503, 'source_unavailable', { retryAt: '2099-01-01T12:00:00+00:00' });

    expect(alert()).toMatch(/^Spotify is limiting Flowkey right now; try again after \d\d:\d\d on 1 Jan\. Request id: r-1$/);
  });

  it('closed while the playlist is being made: it comes in their list, but the DJ stays where the DJ is', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    const request = sent();
    await click('Close');
    await make(request);

    expect(created).toBe(1);
    expect(TestBed.inject(Router).url).toBe('/');
  });

  it('an answer for an earlier dialog leaves the one the DJ opened after it alone', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    const failing = sent();
    await click('Close');
    await click('New playlist');
    await type('Saturday');
    await submit();
    const succeeding = sent();

    await refuse(failing, 409, 'change_refused');
    // In the open dialog, as nothing behind it is announced, and in the sidebar for when the DJ is done here.
    expect(alerts()).toEqual(['“Friday”: Spotify refused to create the playlist. Request id: r-1']);
    expect(missed()).toBe('“Friday”: Spotify refused to create the playlist. Request id: r-1');
    expect(field().getAttribute('aria-invalid')).toBeNull();
    expect(words(root().querySelector('button[type=submit]'))).toBe('Creating…');

    await click('Close');
    await click('New playlist');
    await type('Sunday');
    await make(succeeding);
    expect(dialog().open).toBe(true);
    expect(field().value).toBe('Sunday');
    expect(TestBed.inject(Router).url).toBe('/');
  });

  it('closed before it fails: the sidebar says so with its name and the text of the dialog, until the DJ dismisses it', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    await click('Close');
    expect(missed()).toBe('');

    await refuse(sent(), 503, 'source_unavailable');
    expect(missed()).toBe('“Friday”: Spotify is busy. The playlist may already be there: look in Spotify before you try again. Request id: r-1');
    expect(created).toBe(0);

    root().querySelector<HTMLButtonElement>('button[aria-label="Dismiss"]')!.click();
    await settle();
    expect(missed()).toBe('');
    expect(document.activeElement).toBe(button('New playlist'));
  });

  it('a failure the DJ saw in the dialog is not told again; opening the dialog takes a missed one away', async () => {
    await click('New playlist');
    await type('Friday');
    await submit();
    await refuse(sent(), 409, 'change_refused');
    await click('Cancel');
    expect(missed()).toBe('');

    await click('New playlist');
    await type('Friday');
    await submit();
    await click('Close');
    await refuse(sent(), 409, 'change_refused');
    expect(missed()).not.toBe('');
    await click('New playlist');
    expect(missed()).toBe('');
    expect(alert()).toBe('');
  });
});
