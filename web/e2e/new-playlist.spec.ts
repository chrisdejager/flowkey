import { expect, test } from '@playwright/test';
import { libraryRead, logIn } from './login';

/*
 * Starting a set in Flowkey (UI refresh, US11 to US13) in a real browser: make a playlist, find its first track in the
 * DJ's library, insert a match below it, drag that one to the top. What jsdom cannot show either: where the focus goes
 * with the dialog, and that the second click of a double-click inserts or picks nothing, and a real drag (jsdom has no
 * layout). It adds a playlist to the fake source; the other files do not count on how many there are.
 */

const NEW = 'Friday 9.1.2027';

test('create a playlist, pick a first track with the search, insert a match below it, drag it to the top', async ({ page }) => {
  test.setTimeout(90_000); // run on its own (--grep), the flow sees the first login and waits for its paced read
  await logIn(page);
  await libraryRead(page);
  const open = page.getByRole('button', { name: 'New playlist' });
  const dialog = page.getByRole('dialog', { name: 'New playlist' });
  const name = dialog.getByRole('textbox', { name: 'Name' });

  // With the keyboard: the focus goes into the dialog, Tab does not reach the page behind it, Escape gives it back.
  await open.focus();
  await page.keyboard.press('Enter');
  await expect(name).toBeFocused();
  await expect(dialog).toContainText('New playlists are public on Spotify; you can make them private there.');
  for (let tabs = 0; tabs < 5; tabs++) {
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.activeElement === document.body || document.activeElement?.closest('dialog') !== null)).toBe(true);
  }
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(open).toBeFocused();

  await open.click();
  await expect(name).toBeFocused();
  await name.fill(NEW);
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: NEW })).toBeVisible();
  await expect(dialog).toBeHidden();
  await expect(open).toBeFocused();
  await expect(page.getByRole('list', { name: 'Recent' }).getByRole('link', { name: NEW })).toHaveAttribute('aria-current', 'page');

  // Playing a track in the search only plays it; a double-click on the track itself inserts it once.
  const source = page.getByRole('region', { name: 'Source playlist' });
  await expect(source).toContainText('This playlist is empty');
  const commands: string[] = [];
  page.on('request', (request) => {
    if (request.url().includes('/api/commands/')) {
      commands.push(request.url().split('/').at(-1) ?? '');
    }
  });
  const first = page.getByRole('region', { name: 'First track' });
  await first.getByRole('searchbox', { name: 'Search your library' }).fill('nordvik copper');
  await expect(first.getByRole('listitem')).toHaveCount(1);
  await first.getByRole('button', { name: 'Play Copper Wire' }).click();
  await expect(page.getByRole('contentinfo', { name: 'Player' }).getByRole('button', { name: 'Pause' })).toBeVisible();
  await first.getByRole('button', { name: /^Copper Wire / }).dblclick();

  const matches = page.getByRole('region', { name: 'Matches' });
  const selected = matches.getByRole('region', { name: 'Selected track' });
  await expect(selected).toContainText('Copper Wire');
  await expect(source.getByRole('listitem')).toHaveCount(1);
  expect(commands).toEqual(['play', 'insert-track']);
  await expect(source.getByRole('button', { name: /^1 Copper Wire / })).toBeFocused();

  await matches.getByRole('button', { name: /^Basalt Choir / }).click();
  await source.getByRole('button', { name: 'Insert Basalt Choir below Copper Wire' }).click();
  await expect(selected).toContainText('Basalt Choir');
  await expect(source.getByRole('button', { name: /^1 Copper Wire / })).toBeVisible();
  await expect(source.getByRole('button', { name: /^2 Basalt Choir / })).toBeVisible();
  await expect(page.getByRole('main').getByText('2 tracks', { exact: true })).toBeVisible();

  // Dragging its handle moves it, and is no click: the same track stays selected, and nothing is inserted or played.
  const handle = source.getByRole('button', { name: 'Move Basalt Choir', exact: true });
  await expect(handle).toBeEnabled();
  const from = (await handle.boundingBox())!;
  const to = (await source.getByRole('button', { name: 'Move Copper Wire', exact: true }).boundingBox())!;
  commands.length = 0;
  await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
  await page.mouse.down();
  await page.mouse.move(from.x + from.width / 2, from.y, { steps: 4 });
  await page.mouse.move(to.x + to.width / 2, to.y + to.height / 4, { steps: 10 });
  await page.mouse.up();
  await expect(source.getByRole('button', { name: /^1 Basalt Choir / })).toBeVisible();
  await expect(source.getByRole('button', { name: /^2 Copper Wire / })).toBeVisible();
  await expect(source.getByRole('status')).toHaveText('Basalt Choir moved to place 1.');
  await expect(handle).toBeFocused();
  await expect(selected).toContainText('Basalt Choir');
  expect(commands).toEqual(['move-track']);

  // It is in the playlist, not only on screen.
  await page.reload();
  await expect(source.getByRole('button', { name: /^1 Basalt Choir / })).toBeVisible();
  await expect(source.getByRole('button', { name: /^2 Copper Wire / })).toBeVisible();
});
