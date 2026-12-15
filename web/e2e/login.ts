import { type Page, expect } from '@playwright/test';

/**
 * Logs in through the login screen, as the fake identity ("Test DJ"): the preview runs on fakes, so the API's login
 * comes straight back to its callback. The first login of a run queues a read of the fake library; the reading screen
 * waits for the worker container, then opens the picker. Every later login goes straight to the picker.
 */
export async function logIn(page: Page): Promise<void> {
  await page.goto('/');
  await expect(page).toHaveURL(/\/login$/);
  await page.getByRole('link', { name: 'Log in with Spotify' }).click();
  await expect(page.getByRole('heading', { name: 'Open a playlist' })).toBeVisible({ timeout: 30_000 });
  await expect(page.getByRole('note')).toContainText('Test data');
  await expect(page.getByText('Signed in as Test DJ')).toBeVisible();
}
