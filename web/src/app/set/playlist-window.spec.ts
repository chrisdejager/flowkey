import { playlistWindow } from './playlist-window';
import { item } from './set.testing';

describe('playlistWindow', () => {
  const items = Array.from({ length: 10 }, (_, position) => item(position, `Track ${position}`));
  const positions = (shown: readonly { readonly position: number }[]): number[] => shown.map((i) => i.position);

  it('shows two before and two after the selected position', () => {
    expect(positions(playlistWindow(items, 5))).toEqual([3, 4, 5, 6, 7]);
  });

  it('is clipped at the start and at the end of the playlist', () => {
    expect(positions(playlistWindow(items, 0))).toEqual([0, 1, 2]);
    expect(positions(playlistWindow(items, 1))).toEqual([0, 1, 2, 3]);
    expect(positions(playlistWindow(items, 9))).toEqual([7, 8, 9]);
    expect(positions(playlistWindow(items, 8))).toEqual([6, 7, 8, 9]);
  });

  it('takes the radius it is given', () => {
    expect(positions(playlistWindow(items, 5, 1))).toEqual([4, 5, 6]);
    expect(positions(playlistWindow(items, 5, 0))).toEqual([5]);
  });

  it('returns everything with all, and does not need the selected position to be there', () => {
    expect(playlistWindow(items, 5, 2, true)).toEqual(items);
    expect(playlistWindow(items, 99, 2, true)).toEqual(items);
  });

  it('goes by position, not by index, when positions have gaps', () => {
    const gapped = [item(2, 'a'), item(4, 'b'), item(5, 'c'), item(6, 'd'), item(9, 'e')];

    expect(positions(playlistWindow(gapped, 5))).toEqual([4, 5, 6]);
  });
});
