import { edgeScroll, moved, positionAfter, positionBefore, withMove } from './moving';
import { item, playlist } from './set.testing';

/** The same cases as the domain test: PlaylistTest::moves in api/tests. */
const cases = [
  { name: 'up', from: 3, to: 1, order: 'adbce' },
  { name: 'down', from: 1, to: 3, order: 'acdbe' },
  { name: 'to the first place', from: 4, to: 0, order: 'eabcd' },
  { name: 'to the last place', from: 0, to: 4, order: 'bcdea' },
  { name: 'one up', from: 2, to: 1, order: 'acbde' },
  { name: 'one down', from: 2, to: 3, order: 'abdce' },
  { name: 'to its own place', from: 2, to: 2, order: 'abcde' },
];
const letters = [...'abcde'];

describe('moving a track', () => {
  it.each(cases)('$name: the list, and every position in it', ({ from, to, order }) => {
    const move = { from, to };

    expect(moved(letters, move).join('')).toBe(order);
    expect(letters.map((_, position) => positionAfter(position, move))).toEqual(letters.map((letter) => order.indexOf(letter)));
    expect(letters.map((_, position) => positionBefore(position, move))).toEqual([...order].map((letter) => letters.indexOf(letter)));
  });

  it.each([
    [89, 0], [90, -1], [139, -1], [140, 0], [260, 0], [261, 1], [310, 1], [311, 0],
  ])('at %i, in a list from 100 to 300, scrolls %i', (y, way) => {
    expect(edgeScroll(y, { top: 100, bottom: 300 })).toBe(way);
  });

  it('shows the playlist with the track moved, numbered from the top, and leaves the one it came from alone', () => {
    const before = playlist([item(0, 'A'), item(1, 'B'), item(2, 'C')]);

    const after = withMove(before, { from: 2, to: 0 });

    expect(after).toEqual({ ...before, items: [item(0, 'C'), item(1, 'A'), item(2, 'B')] });
    expect(before.items.map(({ title }) => title)).toEqual(['A', 'B', 'C']);
  });
});
