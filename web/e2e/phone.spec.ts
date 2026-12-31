import { expect, test } from '@playwright/test';
import { libraryRead, logIn } from './login';

/*
 * The same work on a phone, with a finger (UI refresh, slice 6): the sidebar slides in over the page, and the set screen shows the playlist or
 * its matches. What jsdom cannot show: what is in view, that the page behind the sidebar is out of reach, and that the second tap of a
 * double-tap on a match does nothing in the playlist that takes its place. The insert changes a playlist the other files do not use.
 */
test.use({ viewport: { width: 390, height: 664 }, hasTouch: true, isMobile: true });

const SET = 'Perjantaitanssit 6.3.2026';

test('on a phone: open a playlist from the sidebar, select a track, pick a match, insert it', async ({ page }) => {
  test.setTimeout(90_000); // run on its own (--grep), the flow sees the first login and waits for its paced read
  await logIn(page, async () => {
    await page.getByRole('button', { name: 'Open the sidebar' }).tap();
  });
  await libraryRead(page);

  // The focus goes into the sidebar and the page waits behind it; a tap beside it closes it, and the focus comes back.
  const menu = page.getByRole('button', { name: 'Open the sidebar' });
  const sidebar = page.getByRole('complementary', { name: 'Sidebar' });
  const close = sidebar.getByRole('button', { name: 'Close the sidebar' });
  await expect(close).toBeFocused();
  await menu.focus();
  await expect(close).toBeFocused();
  await page.waitForTimeout(500); // as long as the DJ takes to look: a tap within 350 ms counts as the second one of a double-tap on the menu button
  await page.touchscreen.tap(380, 300);
  await expect(sidebar).toBeHidden();
  await expect(menu).toBeFocused();

  await menu.tap();
  await sidebar.getByRole('searchbox', { name: 'Search playlists' }).fill('6.3.2026');
  await sidebar.getByRole('list', { name: 'Playlists' }).getByRole('link', { name: SET }).tap();
  await expect(page.getByRole('heading', { name: SET })).toBeVisible();
  await expect(sidebar).toBeHidden();

  // One column at a time: the playlist, and after a track is selected still the playlist.
  const source = page.getByRole('region', { name: 'Source playlist' });
  const matches = page.getByRole('region', { name: 'Matches' });
  const toMatches = page.getByRole('group', { name: 'Show' }).getByRole('button', { name: /^Matches/ });
  await source.getByRole('button', { name: /^5 Copper Wire / }).tap();
  await expect(toMatches).toHaveText(/Matches \d+/);
  await expect(matches).toBeHidden();
  await source.getByRole('list').evaluate((list) => {
    list.scrollTop = list.scrollHeight;
  });
  await toMatches.tap();
  await expect(source).toBeHidden();
  await expect(matches.getByRole('region', { name: 'Selected track' })).toContainText('Copper Wire');

  const commands: string[] = [];
  page.on('request', (request) => {
    if (request.url().includes('/api/commands/')) {
      commands.push(request.url().split('/').at(-1) ?? '');
    }
  });
  const match = matches.getByRole('button', { name: /^Basalt Choir / });
  await match.scrollIntoViewIfNeeded();
  const box = (await match.boundingBox())!;
  await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2);
  await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2);

  // The playlist takes its place, with both insert slots in view.
  const below = source.getByRole('button', { name: 'Insert Basalt Choir below Copper Wire' });
  await expect(source.getByRole('button', { name: 'Insert Basalt Choir above Copper Wire' })).toBeInViewport({ ratio: 1 });
  await expect(below).toBeInViewport({ ratio: 1 });
  await expect(matches).toBeHidden();
  await below.tap();

  const inserted = source.getByRole('button', { name: /^6 Basalt Choir / });
  await expect(inserted).toBeInViewport({ ratio: 1 });
  await expect(inserted).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByRole('main').getByText('11 tracks', { exact: true })).toBeVisible();
  expect(commands).toEqual(['insert-track']);

  // The page itself never scrolls, in either direction.
  expect(await page.evaluate(() => [document.documentElement.scrollWidth - innerWidth, document.documentElement.scrollHeight - innerHeight])).toEqual([0, 0]);
});
