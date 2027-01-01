import { releasedInFull, releasedText } from './release-date';

describe('releasedText', () => {
  const today = new Date(2027, 2, 15);

  it.each([
    ['2026-11-20', 'Nov 2026'],
    ['2026-11', 'Nov 2026'],
    ['2026-04-01', 'Apr 2026'], // the oldest of the last twelve months
    ['2026-03-31', '2026'],
    ['2019-12-31', '2019'],
    ['2027-05-01', 'May 2027'], // not out yet
    ['2026', '2026'], // the source gave no month
  ])('%s reads as %s', (released, text) => {
    expect(releasedText(released, today)).toBe(text);
  });
});

describe('releasedInFull', () => {
  it.each([
    ['2026-11-01', '1 November 2026'],
    ['2026-11', 'November 2026'],
    ['2026', '2026'],
  ])('%s reads as %s', (released, text) => {
    expect(releasedInFull(released)).toBe(text);
  });
});
