import { matchSummary, searchSummary } from './matching';

describe('matchSummary', () => {
  it('says how many matches there are and how they were chosen, with the distance of the answer', () => {
    expect(matchSummary(3, { low: 102.11, high: 122.11 })).toBe('3 matches in key, within 10 BPM');
    expect(matchSummary(0, { low: 90, high: 102.3 })).toBe('0 matches in key, within 6 BPM');
  });

  it('counts one match as a match', () => {
    expect(matchSummary(1, { low: 102.11, high: 122.11 })).toBe('1 match in key, within 10 BPM');
  });
});

describe('searchSummary', () => {
  it('says how many tracks there are, whatever the key and BPM', () => {
    expect(searchSummary(12, 12)).toBe('12 tracks, whatever the key and BPM');
    expect(searchSummary(1, 1)).toBe('1 track, whatever the key and BPM');
  });

  it('says that the newest are shown when there are more, and what to do about it', () => {
    expect(searchSummary(50, 10083)).toBe('The newest 50 of 10,083 tracks, whatever the key and BPM. Type more to narrow it down.');
  });

  it('says so when nothing is found', () => {
    expect(searchSummary(0, 0)).toBe('Nothing found.');
  });
});
