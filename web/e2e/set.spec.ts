import { type Page, expect, test } from '@playwright/test';

/*
 * The two critical flows of phase 1 in a real browser (03-program-design, test plan), on the preview build with the
 * fixture sample. Elements are found by role and accessible name only. The insert changes the fake source; make e2e
 * resets it to the fixtures before every run, and the play flow does not depend on the insert.
 */

const SET = 'Perjantaitanssit 21.11.2026';

async function openSet(page: Page): Promise<void> {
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
  await page.getByRole('button', { name: /^6 Copper Wire / }).click();
  await expect(page.getByRole('region', { name: 'Selected track' })).toContainText('Copper Wire');

  // A suggestion's choose button (not its "Play Basalt Choir" button, nor its BPM correction) makes it the candidate.
  await page.getByRole('button', { name: /^(?!Play |Double |Halve |Back to ).*Basalt Choir/ }).click();
  const inserted = page.waitForResponse((response) => response.url().endsWith('/api/commands/insert-track'));
  await page.getByRole('button', { name: 'Insert Basalt Choir below Copper Wire' }).click();
  expect((await inserted).status()).toBe(204);

  const selected = page.getByRole('region', { name: 'Selected track' });
  await expect(selected).toContainText('Basalt Choir');
  await expect(selected).toContainText('#7');
  await expect(page.getByRole('heading', { name: /^Source playlist/ })).toContainText('8 tracks');
});

test('play, lose focus, get it back: the bar is frozen, then stopped at 0:00', async ({ page }) => {
  await openSet(page);
  await page.getByRole('button', { name: 'Play Copper Wire' }).click();

  const bar = page.getByRole('contentinfo', { name: 'Player' });
  await expect(bar.getByRole('button', { name: 'Pause' })).toBeVisible();

  await page.evaluate(() => window.dispatchEvent(new Event('blur')));
  await expect(bar).toContainText('Frozen');
  await expect(bar.getByRole('button', { name: 'Play' })).toBeDisabled();

  await page.evaluate(() => window.dispatchEvent(new Event('focus')));
  await expect(bar).toContainText('Stopped');
  await expect(bar.getByRole('slider', { name: 'Position in track' })).toHaveValue('0');
  await expect(bar.getByRole('button', { name: 'Play' })).toBeEnabled();
});
