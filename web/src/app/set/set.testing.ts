import { PlaylistDetail, PlaylistItem, Suggestion, Suggestions } from '../api/types';

/** Answers as the API gives them, for the set page's tests. */
export function item(
  position: number,
  title: string,
  key: string | null = '8A',
  bpm: number | null = 112.11,
  labels: readonly string[] = [],
): PlaylistItem {
  return { position, title, artists: ['Nordvik Collective'], key, bpm, foundYear: 2023, durationMs: 200000, source: 'fake', reference: `ref-${title}`, labels };
}

export function playlist(items: readonly PlaylistItem[], editable = true): PlaylistDetail {
  return { id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable, items };
}

export function suggestion(
  title: string,
  key: string,
  bpm: number,
  foundYear: number | null,
  releaseYear: number | null = 2024,
  labels: readonly string[] = [],
): Suggestion {
  return { title, artists: ['Mika Holm', 'Lune'], key, bpm, foundYear, releaseYear, durationMs: 200000, source: 'fake', reference: `ref-${title}`, labels };
}

export function suggestions(list: readonly Suggestion[]): Suggestions {
  return { reason: null, keys: ['8A', '7A', '9A', '8B'], bpm: { low: 102.11, high: 122.11 }, suggestions: list };
}
