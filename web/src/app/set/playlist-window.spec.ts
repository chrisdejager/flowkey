import { OtherEntry } from '../api/types';
import { playlistWindow } from './playlist-window';
import { PlaylistRow, playlistRows } from './playlist-rows';
import { item } from './set.testing';

describe('playlistWindow', () => {
  const rows = playlistRows({ items: Array.from({ length: 10 }, (_, position) => item(position, `Track ${position}`)), otherEntries: [] });
  const positions = (shown: readonly PlaylistRow[]): number[] => shown.map((row) => row.sourcePosition);

  it('shows two before and two after the selected position', () => {
    expect(positions(playlistWindow(rows, 5))).toEqual([3, 4, 5, 6, 7]);
  });

  it('is clipped at the start and at the end of the playlist', () => {
    expect(positions(playlistWindow(rows, 0))).toEqual([0, 1, 2]);
    expect(positions(playlistWindow(rows, 1))).toEqual([0, 1, 2, 3]);
    expect(positions(playlistWindow(rows, 9))).toEqual([7, 8, 9]);
    expect(positions(playlistWindow(rows, 8))).toEqual([6, 7, 8, 9]);
  });

  it('takes the radius it is given', () => {
    expect(positions(playlistWindow(rows, 5, 1))).toEqual([4, 5, 6]);
    expect(positions(playlistWindow(rows, 5, 0))).toEqual([5]);
  });

  it('returns everything with all, and does not need the selected position to be there', () => {
    expect(playlistWindow(rows, 5, 2, true)).toEqual(rows);
    expect(playlistWindow(rows, 99, 2, true)).toEqual(rows);
    expect(playlistWindow(rows, 99)).toEqual([]);
  });

  it('goes by position, not by index, when positions have gaps', () => {
    const gapped = playlistRows({ items: [item(2, 'a'), item(4, 'b'), item(5, 'c'), item(6, 'd'), item(9, 'e')], otherEntries: [] });

    expect(positions(playlistWindow(gapped, 5))).toEqual([4, 5, 6]);
  });

  it('counts tracks, and shows the other entries between them, not those just outside', () => {
    const other = (sourcePosition: number): OtherEntry => ({ sourcePosition, kind: 'unavailable', name: null, by: null });
    // Spotify: other 0, track 0, track 1, other 3, track 2, track 3, track 4, other 7, track 5.
    const sourcePositions = [1, 2, 4, 5, 6, 8];
    const mixed = playlistRows({
      items: sourcePositions.map((sourcePosition, position) => ({ ...item(position, `Track ${position}`), sourcePosition })),
      otherEntries: [other(0), other(3), other(7)],
    });

    expect(positions(playlistWindow(mixed, 2))).toEqual([1, 2, 3, 4, 5, 6]);
    expect(positions(playlistWindow(mixed, 0, 1))).toEqual([1, 2]);
  });
});
