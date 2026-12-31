import { type Locator, type Page, expect, test } from '@playwright/test';
import { libraryRead, logIn } from './login';

/*
 * Two critical flows of phase 1 in a real browser (03-program-design, test plan), choosing the device of the player sync
 * follow-up, and opening another playlist from far down a long one (the UI refresh's success metric), on the prod build with the fixture sample, each after logging in through the login screen
 * (login.ts). Elements are found by role and accessible name only. The insert changes the fake source; make e2e resets
 * it to the fixtures before every run, and the play flows do not depend on the insert.
 */

const SET = 'Perjantaitanssit 21.11.2026';
/** 64 tracks (fixtures/exportify-sample/extra-playlists.json). */
const LONG = 'All night 2026';

async function openSet(page: Page): Promise<void> {
  test.setTimeout(90_000); // run on its own (--grep), the flow sees the first login and waits for its paced read
  await logIn(page);
  await libraryRead(page);
  await page.goto('/');
  await page.getByRole('searchbox', { name: 'Search playlists' }).fill('tanssit 21.11');
  await page.getByRole('list', { name: 'Playlists' }).getByRole('link', { name: SET }).click();
  await expect(page.getByRole('heading', { name: SET })).toBeVisible();
}

test('select, choose a candidate, insert it below: the inserted track is selected', async ({ page }) => {
  await openSet(page);
  // A row's select button is named by its position, title, artist, key and BPM ("6 Copper Wire Nordvik ...").
  const copperWire = page.getByRole('button', { name: /^6 Copper Wire / });

  // The more-options button of a row (⋯) is out of sight until the DJ hovers the row or comes there with the Tab key;
  // its menu holds the BPM correction.
  const more = page.getByRole('button', { name: 'More options for Copper Wire' });
  await page.mouse.move(0, 0);
  await expect.poll(() => opacity(more)).toBe(0);
  await page.getByRole('button', { name: 'Remove Copper Wire' }).focus();
  await page.keyboard.press('Shift+Tab');
  await expect(more).toBeFocused();
  await expect.poll(() => opacity(more)).toBe(1);
  await page.getByRole('searchbox', { name: 'Search playlists' }).focus();
  await expect.poll(() => opacity(more)).toBe(0);
  await copperWire.hover();
  await expect.poll(() => opacity(more)).toBe(1);
  await more.click();
  const menu = page.getByRole('menu', { name: 'Options for Copper Wire' });
  await expect(menu.getByRole('menuitem')).toHaveText(['BPM ×2', 'BPM ½']);
  await page.keyboard.press('Escape');
  await expect(menu).toBeHidden();

  await copperWire.click();
  await expect(page.getByRole('region', { name: 'Selected track' })).toContainText('Copper Wire');

  // A suggestion's choose button (not its "Play Basalt Choir" button, nor its "More options for Basalt Choir") makes it the candidate.
  await page.getByRole('button', { name: /^(?!Play |More options ).*Basalt Choir/ }).click();
  const inserted = page.waitForResponse((response) => response.url().endsWith('/api/commands/insert-track'));
  await page.getByRole('button', { name: 'Insert Basalt Choir below Copper Wire' }).click();
  expect((await inserted).status()).toBe(204);

  const selected = page.getByRole('region', { name: 'Selected track' });
  await expect(selected).toContainText('Basalt Choir');
  await expect(selected).toContainText('#7');
  await expect(page.getByRole('main').getByText('8 tracks', { exact: true })).toBeVisible();
});

test('play, lose focus, get it back: the bar is frozen, then shows the same track playing on', async ({ page }) => {
  await openSet(page);
  await page.getByRole('button', { name: 'Play Copper Wire' }).click();

  const bar = page.getByRole('contentinfo', { name: 'Player' });
  await expect(bar.getByRole('button', { name: 'Pause' })).toBeVisible();

  await page.evaluate(() => window.dispatchEvent(new Event('blur')));
  await expect(bar).toContainText('Frozen');
  await expect(bar.getByRole('button', { name: 'Play', exact: true })).toBeDisabled();

  // The fake player keeps what it played, so Flowkey's one question finds the track still playing.
  const question = page.waitForResponse((response) => response.url().includes('/api/player?reason=focus'));
  await page.evaluate(() => window.dispatchEvent(new Event('focus')));
  await question;
  await expect(bar.locator('.title')).toHaveText('Copper Wire');
  await expect(bar.getByRole('button', { name: 'Pause' })).toBeEnabled();
  await expect(bar).not.toContainText('Stopped');
  await expect(bar).not.toContainText('Checking Spotify');
});

test('play, then choose another device: the bar plays on there, without a volume on the phone', async ({ page }) => {
  await openSet(page);
  await page.getByRole('button', { name: 'Play Copper Wire' }).click();
  const bar = page.getByRole('contentinfo', { name: 'Player' });
  await expect(bar.getByRole('button', { name: 'Pause' })).toBeVisible();

  // One question to Spotify when the menu opens: the fake player's three devices, the laptop it plays on checked.
  const devices = page.waitForResponse((response) => response.url().endsWith('/api/player/devices'));
  await bar.getByRole('button', { name: 'Choose a device to play on' }).click();
  await devices;
  const menu = bar.getByRole('menu', { name: 'Play on' });
  await expect(menu.getByRole('menuitemradio', { name: 'Fake laptop', checked: true })).toBeVisible();
  await expect(menu.getByRole('menuitemradio', { name: 'Fake TV takes no commands' })).toBeDisabled();

  await menu.getByRole('menuitemradio', { name: 'Fake phone' }).click();
  await expect(menu).toBeHidden();
  await expect(bar.getByRole('button', { name: 'Play on: Fake phone' })).toBeVisible();
  // The phone sets its own volume: the volume button is greyed, and a tap says so.
  const ownVolume = bar.getByRole('button', { name: 'This device sets its own volume' });
  await ownVolume.click();
  await expect(bar.getByRole('status')).toHaveText('This device sets its own volume. Change it on the device.');
  await ownVolume.click();

  // Back from Spotify, the bar still plays the track, on the phone (the fake player keeps both).
  await page.evaluate(() => window.dispatchEvent(new Event('blur')));
  const question = page.waitForResponse((response) => response.url().includes('/api/player?reason=focus'));
  await page.evaluate(() => window.dispatchEvent(new Event('focus')));
  await question;
  await expect(bar.getByRole('button', { name: 'Pause' })).toBeEnabled();
  await expect(bar.getByRole('button', { name: 'Play on: Fake phone' })).toBeEnabled();
});

test('from track 40 of a long playlist one click opens a recent playlist, and the page has not scrolled', async ({ page }) => {
  await openSet(page);
  const search = page.getByRole('searchbox', { name: 'Search playlists' });
  await search.fill('all night');
  await page.getByRole('list', { name: 'Playlists' }).getByRole('link', { name: LONG }).click();
  await expect(page.getByRole('heading', { name: LONG })).toBeVisible();
  await search.press('Escape');
  const source = page.getByRole('region', { name: 'Source playlist' });
  const matches = page.getByRole('region', { name: 'Matches' });
  const recent = page.getByRole('list', { name: 'Recent' });

  // Far down: with the wheel over the playlist, as the DJ does; a click would let Playwright scroll anything into view.
  const track40 = source.getByRole('button', { name: /^40 / });
  await expect(track40).not.toBeInViewport();
  await source.hover();
  await expect(async () => {
    await page.mouse.wheel(0, 400);
    await expect(track40).toBeInViewport({ ratio: 1, timeout: 250 });
  }).toPass();
  await track40.click();
  const summary = matches.getByText(/\d+ matches/);
  await expect(matches.getByRole('region', { name: 'Selected track' })).toContainText('#40');
  await expect(summary).toBeInViewport();
  await expect(matches.getByRole('button', { name: /^Play / }).first()).toBeInViewport();
  expect(await scrolled(page)).toEqual([]);

  // To the end of the playlist: the matches are still there.
  await source.hover();
  await page.mouse.wheel(0, 10_000);
  await expect(source.getByRole('button', { name: /^64 / })).toBeInViewport();
  await expect(summary).toBeInViewport();
  expect(await scrolled(page)).toEqual([]);

  // The other playlist is in view under Recent, the open one marked: one click.
  const other = recent.getByRole('link', { name: SET });
  await expect(recent.getByRole('link', { name: LONG })).toHaveAttribute('aria-current', 'page');
  await expect(other).toBeInViewport({ ratio: 1 });
  await other.click();
  await expect(page.getByRole('heading', { name: SET })).toBeVisible();
  expect(await scrolled(page)).toEqual([]);

  // On a small laptop too a row of the suggestions fits its column: nothing scrolls sideways.
  await page.setViewportSize({ width: 1100, height: 800 });
  await source.getByRole('button', { name: /^6 Copper Wire / }).click();
  const list = matches.getByRole('list', { name: 'Suggestions' });
  await expect(list).toBeVisible();
  expect(await list.evaluate((element) => element.scrollWidth - element.clientWidth)).toBe(0);
});

/** How much of an element the DJ sees: its own opacity and that of everything it is in. */
function opacity(locator: Locator): Promise<number> {
  return locator.evaluate((element) => {
    let seen = 1;
    for (let at: Element | null = element; at !== null; at = at.parentElement) {
      seen *= Number(getComputedStyle(at).opacity);
    }
    return seen;
  });
}

/** The parts of the page around the columns that scrolled or could scroll: none, on the set screen. */
function scrolled(page: Page): Promise<string[]> {
  return page.evaluate(() =>
    [document.documentElement, document.body, ...document.querySelectorAll('main')]
      .filter((element) => element.scrollTop !== 0 || element.scrollHeight > element.clientHeight)
      .map((element) => element.tagName),
  );
}
