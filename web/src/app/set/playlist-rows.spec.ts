import { OtherEntry } from '../api/types';
import { otherEntryText, playlistRows, rowKeys } from './playlist-rows';
import { item } from './set.testing';

describe('playlistRows', () => {
  const other = (sourcePosition: number, name: string | null = null): OtherEntry => ({ sourcePosition, kind: 'local_file', name, by: null });

  it('is the items in order while the playlist holds only tracks', () => {
    const items = [item(0, 'a'), item(1, 'b')];

    expect(playlistRows({ items, otherEntries: [] })).toEqual([
      { kind: 'item', sourcePosition: 0, item: items[0] },
      { kind: 'item', sourcePosition: 1, item: items[1] },
    ]);
  });

  it('puts every other entry at its position in Spotify, between, before and after the items', () => {
    const a = { ...item(0, 'a'), sourcePosition: 1 };
    const b = { ...item(1, 'b'), sourcePosition: 3 };

    const rows = playlistRows({ items: [a, b], otherEntries: [other(0, 'Intro'), other(2, 'Middle'), other(4, 'Outro')] });

    expect(rows.map((row) => [row.sourcePosition, row.kind, row.kind === 'item' ? row.item.title : row.entry.name])).toEqual([
      [0, 'other', 'Intro'],
      [1, 'item', 'a'],
      [2, 'other', 'Middle'],
      [3, 'item', 'b'],
      [4, 'other', 'Outro'],
    ]);
  });
});

describe('otherEntryText', () => {
  it('names a local file or an episode, with who made it and its kind under it', () => {
    expect(otherEntryText({ sourcePosition: 0, kind: 'local_file', name: 'Drum Circle', by: 'Someone' })).toEqual({
      title: 'Drum Circle',
      detail: 'Someone · Local file',
      reason: 'A local file: Flowkey cannot play or change it.',
    });
    expect(otherEntryText({ sourcePosition: 0, kind: 'episode', name: 'Breathwork 12', by: 'The Slow Show' })).toEqual({
      title: 'Breathwork 12',
      detail: 'The Slow Show · Episode',
      reason: 'An episode: Flowkey cannot play or change it.',
    });
  });

  it('falls back to the kind as the title when Spotify gives no name, and does not say the kind twice', () => {
    expect(otherEntryText({ sourcePosition: 0, kind: 'local_file', name: null, by: null })).toEqual({
      title: 'Local file',
      detail: '',
      reason: 'A local file: Flowkey cannot play or change it.',
    });
    expect(otherEntryText({ sourcePosition: 0, kind: 'episode', name: null, by: 'The Slow Show' })).toEqual({
      title: 'Episode',
      detail: 'The Slow Show',
      reason: 'An episode: Flowkey cannot play or change it.',
    });
  });

  it('leaves out an empty name or maker, so no separator dangles', () => {
    expect(otherEntryText({ sourcePosition: 0, kind: 'local_file', name: 'Drum Circle', by: '' }).detail).toBe('Local file');
    expect(otherEntryText({ sourcePosition: 0, kind: 'local_file', name: '', by: 'Someone' })).toEqual({
      title: 'Local file',
      detail: 'Someone',
      reason: 'A local file: Flowkey cannot play or change it.',
    });
  });

  it('shows an empty entry as an unavailable track, with nothing under it', () => {
    expect(otherEntryText({ sourcePosition: 0, kind: 'unavailable', name: null, by: null })).toEqual({
      title: 'Unavailable track',
      detail: '',
      reason: 'Spotify no longer has this track: Flowkey cannot play or change it.',
    });
  });
});

describe('rowKeys', () => {
  const [a, b, c] = [item(0, 'A'), item(1, 'B'), item(2, 'C')];
  const [first, second, third] = [{}, {}, {}];

  it('gives every row of a new list a key of its own, a track that is in there twice too', () => {
    expect(new Set(rowKeys([a, b, a], undefined, [])).size).toBe(3);
  });

  it('a track keeps its key wherever it is now; a new one gets a new key', () => {
    const [atC, atA, atB] = rowKeys([c, a, b], [a, b], [first, second]);

    expect(atA).toBe(first);
    expect(atB).toBe(second);
    expect([first, second]).not.toContain(atC);
  });

  it('of a track that is in there twice, the first keeps the first key and the second the second', () => {
    const keys = rowKeys([b, a, a], [a, b, a], [first, second, third]);

    expect(keys[0]).toBe(second);
    expect(keys[1]).toBe(first);
    expect(keys[2]).toBe(third);
  });

  it('does not take the same reference in another source for the same track', () => {
    expect(rowKeys([{ ...a, source: 'spotify' }], [a], [first])[0]).not.toBe(first);
  });
});
