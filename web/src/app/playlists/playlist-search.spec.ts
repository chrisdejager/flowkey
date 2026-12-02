import { PlaylistSummary } from '../api/types';
import { matchPlaylists, recentPlaylistIds, rememberPlaylist } from './playlist-search';

const playlist = (name: string): PlaylistSummary => ({ id: name, name, trackCount: 1, editable: true });

describe('matchPlaylists', () => {
  const all = ['Flowing 2025', 'flowing 2026', 'Stilte'].map(playlist);

  it('matches a substring of the name, ignoring case and surrounding spaces, in the given order', () => {
    expect(matchPlaylists(all, ' FLOW ').map((p) => p.name)).toEqual(['Flowing 2025', 'flowing 2026']);
    expect(matchPlaylists(all, 'ilt').map((p) => p.name)).toEqual(['Stilte']);
  });

  it('matches nothing for an empty query', () => {
    expect(matchPlaylists(all, '')).toEqual([]);
    expect(matchPlaylists(all, '   ')).toEqual([]);
  });
});

describe('recent playlists', () => {
  let store: Map<string, string>;
  const storage = {
    getItem: (key: string): string | null => store.get(key) ?? null,
    setItem: (key: string, value: string): void => void store.set(key, value),
  };

  beforeEach(() => {
    store = new Map();
  });

  it('starts empty', () => {
    expect(recentPlaylistIds(storage)).toEqual([]);
  });

  it('keeps the most recent first, once each, at most ten', () => {
    for (const id of ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k']) {
      rememberPlaylist(id, storage);
    }
    rememberPlaylist('f', storage);

    expect(recentPlaylistIds(storage)).toEqual(['f', 'k', 'j', 'i', 'h', 'g', 'e', 'd', 'c', 'b']);
  });

  it('treats stored rubbish as empty', () => {
    store.set('flowkey.recent-playlists', '{not json');
    expect(recentPlaylistIds(storage)).toEqual([]);
    store.set('flowkey.recent-playlists', '{"a":1}');
    expect(recentPlaylistIds(storage)).toEqual([]);
    store.set('flowkey.recent-playlists', '["a", 3, "b"]');
    expect(recentPlaylistIds(storage)).toEqual(['a', 'b']);
  });

  it('survives a storage that refuses to write', () => {
    expect(() => rememberPlaylist('a', { getItem: () => null, setItem: () => { throw new Error('full'); } })).not.toThrow();
  });
});
