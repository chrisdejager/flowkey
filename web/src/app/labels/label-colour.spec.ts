import { labelChipClass } from './label-colour';

describe('labelChipClass', () => {
  it('gives the first five labels the five colours in order', () => {
    expect([0, 1, 2, 3, 4].map(labelChipClass)).toEqual(['chip-0', 'chip-1', 'chip-2', 'chip-3', 'chip-4']);
  });

  it('cycles when the DJ has more labels than colours', () => {
    expect(labelChipClass(5)).toBe('chip-0');
    expect(labelChipClass(12)).toBe('chip-2');
  });

  it('uses the neutral chip for a label that is not in their list (yet)', () => {
    expect(labelChipClass(-1)).toBe('chip-none');
  });
});
