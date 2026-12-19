const RECENT_KEY = 'flowkey.recent-playlists';
const RECENT_MAX = 10;

/** The ids of the playlists she opened last, most recent first. Kept in this browser only (a two-way door). */
export function recentPlaylistIds(storage: Pick<Storage, 'getItem'> = localStorage): readonly string[] {
  try {
    // Nothing stored parses as null, which is not a list: the same as no recent playlists.
    const stored: unknown = JSON.parse(storage.getItem(RECENT_KEY)!);
    return Array.isArray(stored) ? stored.filter((id): id is string => typeof id === 'string') : [];
  } catch {
    return [];
  }
}

export function rememberPlaylist(id: string, storage: Pick<Storage, 'getItem' | 'setItem'> = localStorage): void {
  const ids = [id, ...recentPlaylistIds(storage).filter((other) => other !== id)].slice(0, RECENT_MAX);
  try {
    storage.setItem(RECENT_KEY, JSON.stringify(ids));
  } catch {
    // Storage full or blocked: the recent list is a convenience, not state.
  }
}
