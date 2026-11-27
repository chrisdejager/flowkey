/** The position in the track: where it started plus the time since, kept inside the track. Pure, so the clock tests need no timers. */
export function elapsedMs(offsetMs: number, startedAt: number, now: number, durationMs: number): number {
  return clampMs(offsetMs + now - startedAt, durationMs);
}

/** A position kept between the start and the end of the track. */
export function clampMs(positionMs: number, durationMs: number): number {
  return Math.min(durationMs, Math.max(0, positionMs));
}

/** Minutes and seconds, like Spotify: 3:41. */
export function formatTime(ms: number): string {
  const seconds = Math.floor(ms / 1000);
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}
