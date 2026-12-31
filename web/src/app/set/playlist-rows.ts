import { OtherEntry, PlaylistDetail, PlaylistItem } from '../api/types';

/** A row of a playlist as Spotify shows it: one of its items, or an other entry (greyed and inert). */
export type PlaylistRow =
  | { readonly kind: 'item'; readonly sourcePosition: number; readonly item: PlaylistItem }
  | { readonly kind: 'other'; readonly sourcePosition: number; readonly entry: OtherEntry };

/** The items and the other entries of a playlist in one list, in Spotify's order. Pure. */
export function playlistRows(playlist: Pick<PlaylistDetail, 'items' | 'otherEntries'>): readonly PlaylistRow[] {
  const rows: PlaylistRow[] = [
    ...playlist.items.map((item): PlaylistRow => ({ kind: 'item', sourcePosition: item.sourcePosition, item })),
    ...playlist.otherEntries.map((entry): PlaylistRow => ({ kind: 'other', sourcePosition: entry.sourcePosition, entry })),
  ];
  return rows.sort((a, b) => a.sourcePosition - b.sourcePosition);
}

/** What a greyed row says: its title, a muted line under it, and why Flowkey cannot play or change it (its accessible text). */
export interface OtherEntryText {
  readonly title: string;
  readonly detail: string;
  readonly reason: string;
}

const kinds: Readonly<Record<OtherEntry['kind'], { readonly title: string; readonly reason: string }>> = {
  local_file: { title: 'Local file', reason: 'A local file: Flowkey cannot play or change it.' },
  episode: { title: 'Episode', reason: 'An episode: Flowkey cannot play or change it.' },
  unavailable: { title: 'Unavailable track', reason: 'Spotify no longer has this track: Flowkey cannot play or change it.' },
};

/**
 * A local file or an episode shows its name with its kind under it, or else its kind as the title (said once); an
 * empty entry "Unavailable track". An empty name or maker counts as none. Pure.
 */
export function otherEntryText(entry: OtherEntry): OtherEntryText {
  const kind = kinds[entry.kind];
  const name = entry.name === '' ? null : entry.name;
  return {
    title: name ?? kind.title,
    detail: [entry.by, name === null ? null : kind.title].filter((part): part is string => part !== null && part !== '').join(' · '),
    reason: kind.reason,
  };
}

/** What a row is, whatever its position and whatever is known about its track: a list that changes moves the row and does not fill another one. */
export type RowKey = object;

/**
 * The keys of the rows for these items: a track keeps the key it had in the list before, if there was one. Of a track that is in there
 * twice, the first one keeps the first one's key, and so on. Pure.
 */
export function rowKeys(items: readonly Track[], before: readonly Track[] | undefined, keys: readonly RowKey[]): readonly RowKey[] {
  const left = new Map<string, RowKey[]>();
  before?.forEach((item, position) => left.set(trackOf(item), [...(left.get(trackOf(item)) ?? []), keys[position]]));
  return items.map((item) => left.get(trackOf(item))?.shift() ?? {});
}

type Track = Pick<PlaylistItem, 'source' | 'reference'>;

/** What says which track it is, in one string. */
export function trackOf(track: Track): string {
  return `${track.source}\n${track.reference}`;
}
