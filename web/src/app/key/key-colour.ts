/** The Camelot codes: 1 to 12, A (minor) or B (major). */
const CAMELOT = /^([1-9]|1[0-2])([AB])$/;
const HUE_OF_1 = 20;
const HUE_STEP = 30;

/**
 * The colour of a key, as the Camelot wheel has it: a step on the wheel is a twelfth of the colour circle, so keys that
 * mix well have neighbouring hues (12 borders 1), and A is the deeper, B the lighter shade of one hue. Null for a code
 * that is no Camelot key. The contrast of the text on all 24 is in docs/design.md.
 */
export function keyColour(code: string | null): string | null {
  const key = code?.match(CAMELOT);
  if (!key) {
    return null;
  }
  const [, number, letter] = key;
  return `oklch(${letter === 'A' ? 0.7 : 0.82} 0.14 ${(Number(number) - 1) * HUE_STEP + HUE_OF_1})`;
}
