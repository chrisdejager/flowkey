import { Provider } from '@angular/core';
import { BpmFactor, FoundTrack, OtherEntry, PlayerSnapshot, PlaylistDetail, PlaylistItem, Suggestion, Suggestions } from '../api/types';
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
    keyBpmStatus: key === null || bpm === null ? 'pending' : 'found',
    foundYear: 2023,
    durationMs: 200000,
    source: 'fake',
    reference: `ref-${title}`,
    labels,
  };
}

export function playlist(items: readonly PlaylistItem[], editable = true, holdsOtherEntries = false, otherEntries: readonly OtherEntry[] = []): PlaylistDetail {
  return { id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable, holdsOtherEntries, itemsKnown: true, items, otherEntries };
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

/** A track of the DJ's library as a search finds it: without a key and BPM unless given. */
export function found(title: string, inPlaylist = false, key: string | null = null, bpm: number | null = null): FoundTrack {
  return { ...suggestion(title, '1A', 1, 2024), key, bpm, inPlaylist };
}

/** The words the DJ reads in an element, one space between the texts of its parts. */
export function words(element: Element | null): string {
  if (element === null) {
    return '';
  }
  // The open menu of a BPM belongs to no row (set-page.bpm-menu.spec.ts), so it is not read here.
  const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, (node) =>
    node.parentElement?.closest('[role=menu]') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT,
  );
  const parts: string[] = [];
  for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
    parts.push(node.textContent ?? '');
  }
  return parts.join(' ').replace(/\s+/g, ' ').trim();
}

/** The insert slots take a click only some time after they appeared (SLOT_PAUSE_MS): waits as the DJ does who means it. */
export async function slotsReady(root: HTMLElement): Promise<void> {
  while (root.querySelector('.slot[aria-disabled]') !== null) {
    await new Promise((resolve) => setTimeout(resolve, 20));
  }
}
