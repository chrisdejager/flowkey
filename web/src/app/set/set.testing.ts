import { Provider } from '@angular/core';
import { BpmFactor, OtherEntry, PlayerSnapshot, PlaylistDetail, PlaylistItem, Suggestion, Suggestions } from '../api/types';
import { RecentPlaylists } from '../playlists/recent-playlists';

/** For the set screen's specs: the recent playlists (`RecentPlaylists`, with a spec of its own) ask the API nothing here. */
export const NO_RECENT: Provider = { provide: RecentPlaylists, useValue: { remember: () => undefined, load: () => Promise.resolve() } };

/** GET /api/player when Spotify plays nothing: the player bar's question when focus comes back. */
export const NOTHING_PLAYS: PlayerSnapshot = { state: 'nothing', positionMs: 0, track: null, playlist: null, device: null };

/** Answers as the API gives them, for the set page's tests. */
export function item(
  position: number,
  title: string,
  key: string | null = '8A',
  bpm: number | null = 112.11,
  labels: readonly string[] = [],
  bpmFactor: BpmFactor = 1,
): PlaylistItem {
  return {
    position,
    sourcePosition: position,
    recordingId: `rec-${title}`,
    title,
    artists: ['Nordvik Collective'],
    key,
    bpm,
    bpmFactor,
    foundYear: 2023,
    durationMs: 200000,
    source: 'fake',
    reference: `ref-${title}`,
    labels,
  };
}

export function playlist(items: readonly PlaylistItem[], editable = true, holdsOtherEntries = false, otherEntries: readonly OtherEntry[] = []): PlaylistDetail {
  return { id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable, holdsOtherEntries, items, otherEntries };
}

export function suggestion(
  title: string,
  key: string,
  bpm: number,
  foundYear: number | null,
  releaseYear: number | null = 2024,
  labels: readonly string[] = [],
  bpmFactor: BpmFactor = 1,
): Suggestion {
  return {
    recordingId: `rec-${title}`,
    title,
    artists: ['Mika Holm', 'Lune'],
    key,
    bpm,
    bpmFactor,
    foundYear,
    releaseYear,
    durationMs: 200000,
    source: 'fake',
    reference: `ref-${title}`,
    labels,
  };
}

export function suggestions(list: readonly Suggestion[]): Suggestions {
  return { reason: null, keys: ['8A', '7A', '9A', '8B'], bpm: { low: 102.11, high: 122.11 }, suggestions: list };
}
