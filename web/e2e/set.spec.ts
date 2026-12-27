import { type Page, expect, test } from '@playwright/test';
import { libraryRead, logIn } from './login';

/*
 * Two critical flows of phase 1 in a real browser (03-program-design, test plan), and choosing the device of the
 * player sync follow-up, on the preview build with the fixture sample, each after logging in through the login screen
 * (login.ts). Elements are found by role and accessible name only. The insert changes the fake source; make e2e resets
 * it to the fixtures before every run, and the play flows do not depend on the insert.
 */

const SET = 'Perjantaitanssit 21.11.2026';

async function openSet(page: Page): Promise<void> {
  test.setTimeout(90_000); // run on its own (--grep), the flow sees the first login and waits for its paced read
  await logIn(page);
  await libraryRead(page);
  await page.goto('/');
  const search = page.getByRole('searchbox', { name: 'Search playlists' });
  await expect(search).toBeFocused();
  await search.fill('tanssit 21.11');
  await page.getByRole('link', { name: SET }).click();
  await expect(page.getByRole('heading', { name: SET })).toBeVisible();
}

test('select, choose a candidate, insert it below: the inserted track is selected', async ({ page }) => {
  await openSet(page);
  // A row's select button is named by its position, title, artist, key and BPM ("6 Copper Wire Nordvik ...").
  const copperWire = page.getByRole('button', { name: /^6 Copper Wire / });

  // The more-options button of a row (⋯) shows on hover only; its menu holds the BPM correction.
  const more = page.getByRole('button', { name: 'More options for Copper Wire' });
  await page.mouse.move(0, 0);
  await expect(more).toBeHidden();
  await copperWire.hover();
  await expect(more).toBeVisible();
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
  await expect(page.getByRole('heading', { name: /^Source playlist/ })).toContainText('8 tracks');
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
