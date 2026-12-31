import { clampMs, elapsedMs, formatLength, formatTime } from './player-clock';

describe('elapsedMs', () => {
  it('is where it started plus the time since', () => {
    expect(elapsedMs(10_000, 1_000, 31_000, 200_000)).toBe(40_000);
  });

  it('is the offset the moment it starts', () => {
    expect(elapsedMs(0, 5_000, 5_000, 200_000)).toBe(0);
  });

  it('never passes the duration', () => {
    expect(elapsedMs(190_000, 0, 20_000, 200_000)).toBe(200_000);
  });

  it('never goes below 0, also when the clock runs backwards', () => {
    expect(elapsedMs(0, 5_000, 4_000, 200_000)).toBe(0);
  });
});

describe('clampMs', () => {
  it('keeps a position inside the track', () => {
    expect(clampMs(-5, 200)).toBe(0);
    expect(clampMs(120, 200)).toBe(120);
    expect(clampMs(250, 200)).toBe(200);
  });
});

describe('formatTime', () => {
  it('shows minutes and seconds, rounding down to the second', () => {
    expect(formatTime(0)).toBe('0:00');
    expect(formatTime(999)).toBe('0:00');
    expect(formatTime(1_000)).toBe('0:01');
    expect(formatTime(30_000)).toBe('0:30');
    expect(formatTime(80_000)).toBe('1:20');
    expect(formatTime(221_900)).toBe('3:41');
    expect(formatTime(4_199_000)).toBe('69:59');
  });
});

describe('formatLength', () => {
  it('counts whole minutes, and hours from an hour on', () => {
    expect(formatLength(0)).toBe('0 min');
    expect(formatLength(51.6 * 60_000)).toBe('52 min');
    expect(formatLength(59.6 * 60_000)).toBe('1 hr 0 min');
    expect(formatLength(247 * 60_000)).toBe('4 hr 7 min');
  });
});
