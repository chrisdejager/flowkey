import { PlayerState } from './player.store';
import { mainButtonLabel, stateText } from './player-labels';

describe('player bar labels', () => {
  it.each<[PlayerState, string]>([
    ['playing', 'Pause'],
    ['ended', 'Play again from the start'],
    ['paused', 'Play'],
    ['stopped', 'Play'],
    ['frozen', 'Play'],
  ])('names the main button %s: %s', (state, label) => {
    expect(mainButtonLabel(state)).toBe(label);
  });

  it.each<[PlayerState, string | null]>([
    ['stopped', 'Stopped'],
    ['frozen', 'Frozen'],
    ['ended', 'Played to its end'],
    ['playing', null],
    ['paused', null],
  ])('says of a track that is %s: %s', (state, text) => {
    expect(stateText(state)).toBe(text);
  });
});
