import { type Page, expect } from '@playwright/test';

/**
 * Logs in through the login screen, as the fake identity ("Test DJ"): this build runs on fakes, so the API's login
 * comes straight back to its callback. The DJ lands on `/`, beside their playlists, at once (a new browser remembers none to go on to); the first login of a run queues a read of the
 * fake library, which the worker container reads meanwhile (slowly in `make e2e`: FAKE_SOURCE_CALL_INTERVAL_MS).
 * On a phone `showSidebar` opens the sidebar, which says who is signed in.
 */
export async function logIn(page: Page, showSidebar?: () => Promise<void>): Promise<void> {
  await page.goto('/');
  await expect(page).toHaveURL(/\/login$/);
  await page.getByRole('link', { name: 'Log in with Spotify' }).click();
  await expect(page.getByRole('heading', { name: 'Open a playlist' })).toBeVisible();
  await expect(page.getByRole('note')).toContainText('Test data');
  await showSidebar?.();
  await expect(page.getByText('Signed in as Test DJ')).toBeVisible();
}

/** Waits until the DJ's latest library read is done (GET /api/sync, with the page's session). */
export async function libraryRead(page: Page): Promise<void> {
  await expect
    .poll(async () => ((await (await page.request.get('/api/sync')).json()) as { state: string }).state, { timeout: 90_000 })
    .toBe('done');
}
