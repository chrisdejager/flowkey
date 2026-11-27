/**
 * The part of an opened playlist mode Playlists shows: `radius` tracks before and after the selected position
 * (2 by default), clipped at both ends, or the whole playlist with `all`. Pure; items are told apart by position.
 */
export function playlistWindow<T extends { readonly position: number }>(
  items: readonly T[],
  selected: number,
  radius = 2,
  all = false,
): readonly T[] {
  return all ? items : items.filter((item) => Math.abs(item.position - selected) <= radius);
}
