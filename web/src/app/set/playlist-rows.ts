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

const kinds: Readonly<Record<OtherEntry['kind'], { readonly title: string; readonly label: string | null; readonly reason: string }>> = {
  local_file: { title: 'Local file', label: 'Local file', reason: 'A local file: Flowkey cannot play or change it.' },
  episode: { title: 'Episode', label: 'Episode', reason: 'An episode: Flowkey cannot play or change it.' },
  unavailable: { title: 'Unavailable track', label: null, reason: 'Spotify no longer has this track: Flowkey cannot play or change it.' },
};

/** A local file or an episode shows its name (its kind when it has none), an empty entry "Unavailable track". Pure. */
export function otherEntryText(entry: OtherEntry): OtherEntryText {
  const kind = kinds[entry.kind];
  return {
    title: entry.name ?? kind.title,
    detail: [entry.by, kind.label].filter((part) => part !== null).join(' · '),
    reason: kind.reason,
  };
}
