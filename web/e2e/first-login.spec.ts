import { expect, test } from '@playwright/test';
import { libraryRead, logIn } from './login';

/*
 * The DJ's first login on a large library (follow-up F4): the DJ lands in Flowkey at once, while the worker reads their
 * library. `make e2e` paces the fake source's read (FAKE_SOURCE_CALL_INTERVAL_MS=1000), so the read of the e2e sample
 * (25 playlists, fixtures/exportify-sample) takes about half a minute. The sidebar shows only playlists read with their
 * items and loads its first page again as the read goes on; once it is done, the first 20 show and More adds the rest.
 * Run first of the files (alphabetical), so it sees the first login; on its own (--grep) it passes as well.
 */
test('the first login lands in Flowkey while their library is read; the sidebar fills, and More shows the rest', async ({ page }) => {
  test.setTimeout(90_000); // the paced read, and the sidebar's refills at most every 10 s
  await logIn(page);
  const sidebar = page.getByRole('complementary', { name: 'Sidebar' });
  const rows = sidebar.getByRole('list', { name: 'Playlists' }).getByRole('listitem');

  await expect(sidebar).toContainText(/Listing your playlists|Reading \d+ of 25 playlists|Reading your library…/);
  await expect(rows.first()).toBeVisible({ timeout: 30_000 });
  const early = await rows.count();
  expect(early).toBeLessThan(20);
  await expect.poll(() => rows.count(), { timeout: 30_000 }).toBeGreaterThan(early);

  await libraryRead(page);
  await expect(rows).toHaveCount(20, { timeout: 15_000 });
  await expect(sidebar.getByRole('button', { name: 'Refresh' })).toBeEnabled();
  await sidebar.getByRole('button', { name: 'More' }).click();
  await expect(rows).toHaveCount(25);
  await expect(rows.last()).toContainText('Warm-up 12');
});
