import { PlaylistRow } from './playlist-rows';

/**
 * The part of an opened playlist mode Playlists shows: from `radius` tracks before the selected position to `radius`
 * after it (2 by default), clipped at both ends, with the other entries between them; or every row with `all`. Pure;
 * items are told apart by position.
 */
export function playlistWindow(rows: readonly PlaylistRow[], selected: number, radius = 2, all = false): readonly PlaylistRow[] {
  const near = rows.filter((row) => row.kind === 'item' && Math.abs(row.item.position - selected) <= radius).map((row) => row.sourcePosition);
  // No track near: from Infinity to -Infinity, nothing.
  return all ? rows : rows.filter((row) => row.sourcePosition >= Math.min(...near) && row.sourcePosition <= Math.max(...near));
}
