import { bpmDifference, keyRelation, matchSummary } from './matching';

describe('keyRelation', () => {
  it('names the step on the wheel, with 12 bordering 1', () => {
    expect(keyRelation('8A', '8A')).toBe('=');
    expect(keyRelation('8A', '9A')).toBe('+1');
    expect(keyRelation('8A', '7A')).toBe('−1');
    expect(keyRelation('12B', '1B')).toBe('+1');
    expect(keyRelation('1B', '12B')).toBe('−1');
    expect(keyRelation('10A', '11A')).toBe('+1');
  });

  it('names the other letter', () => {
    expect(keyRelation('8A', '8B')).toBe('A↔B');
    expect(keyRelation('11B', '11A')).toBe('A↔B');
  });
});

describe('bpmDifference', () => {
  it('rounds to whole beats with a sign', () => {
    expect(bpmDifference(112.11, 117.02)).toBe('+5');
    expect(bpmDifference(112.11, 111.02)).toBe('−1');
    expect(bpmDifference(112.11, 106.11)).toBe('−6');
    expect(bpmDifference(112.11, 112.02)).toBe('±0');
    expect(bpmDifference(110, 110.6)).toBe('+1');
    expect(bpmDifference(110, 109.4)).toBe('−1');
  });
});

describe('matchSummary', () => {
  it('says how many matches there are and how they were chosen, with the distance of the answer', () => {
    expect(matchSummary(3, { low: 102.11, high: 122.11 })).toBe('3 matches in key, within 10 BPM');
    expect(matchSummary(0, { low: 90, high: 102.3 })).toBe('0 matches in key, within 6 BPM');
  });

  it('counts one match as a match', () => {
    expect(matchSummary(1, { low: 102.11, high: 122.11 })).toBe('1 match in key, within 10 BPM');
  });
});
