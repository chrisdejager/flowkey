import { recentPlaylistIds, rememberPlaylist } from './playlist-search';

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
