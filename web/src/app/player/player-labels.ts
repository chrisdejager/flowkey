import { PlayerState } from './player.store';

/**
 * What the player bar's main button is called in each state: it pauses what plays; after the end of the track it
 * plays that track again from 0:00 and must not look like a plain resume (Chris, 2026-12-16).
 */
export function mainButtonLabel(state: PlayerState): string {
  switch (state) {
    case 'playing':
      return 'Pause';
    case 'ended':
      return 'Play again from the start';
    default:
      return 'Play';
  }
}

/**
 * What the bar says about its track when it does not play it. After the end it claims neither playing nor stopped:
 * Spotify may be playing her next track.
 */
export function stateText(state: PlayerState): string | null {
  switch (state) {
    case 'stopped':
      return 'Stopped';
    case 'paused':
      return 'Paused';
    case 'frozen':
      return 'Frozen';
    case 'checking':
      return 'Checking Spotify…';
    case 'ended':
      return 'Played to its end';
    default:
      return null;
  }
}
