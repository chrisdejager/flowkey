import { keyColour } from './key-colour';

const NUMBERS = Array.from({ length: 12 }, (_, index) => index + 1);

/** The parts of an `oklch(<lightness> <chroma> <hue>)`. */
function parts(code: string): { readonly lightness: number; readonly hue: number } {
  const [, lightness, hue] = /^oklch\(([\d.]+) [\d.]+ ([\d.]+)\)$/.exec(keyColour(code) ?? '') ?? [];
  return { lightness: Number(lightness), hue: Number(hue) };
}

describe('keyColour', () => {
  it('gives the 24 keys 24 different colours', () => {
    const colours = NUMBERS.flatMap((number) => [keyColour(`${number}A`), keyColour(`${number}B`)]);

    expect(new Set(colours).size).toBe(24);
    expect(colours).not.toContain(null);
  });

  it('starts the wheel at the red of the design', () => {
    expect(keyColour('1A')).toBe('oklch(0.7 0.14 20)');
    expect(keyColour('8B')).toBe('oklch(0.82 0.14 230)');
  });

  it('puts neighbours on the wheel 30 degrees of hue apart, also 12 and 1', () => {
    for (const letter of ['A', 'B']) {
      const steps = NUMBERS.map((number) => (parts(`${(number % 12) + 1}${letter}`).hue - parts(`${number}${letter}`).hue + 360) % 360);

      expect(steps).toEqual(NUMBERS.map(() => 30));
    }
  });

  it('gives both letters of a number one hue, A the deeper and B the lighter shade', () => {
    for (const number of NUMBERS) {
      const [a, b] = [parts(`${number}A`), parts(`${number}B`)];

      expect(a.hue).toBe(b.hue);
      expect(a.lightness).toBeLessThan(b.lightness);
    }
  });

  it.each([null, '', '–', 'A', '8', '0A', '13B', '08A', '8C', '8a', '8AB', '18A', 'x8A', ' 8A'])('has no colour for %j, which is no Camelot key', (code) => {
    expect(keyColour(code)).toBeNull();
  });
});
