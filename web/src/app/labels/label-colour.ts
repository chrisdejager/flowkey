/** The chip colours of the design (docs/design.md): `.chip-0` to `.chip-4` in styles.css. */
export const CHIP_COLOURS = 5;

/** The chip class of the label at a sort order (0-based, the order the DJ made them in); cycles when the DJ has more labels than colours. */
export function labelChipClass(sortOrder: number): string {
  return sortOrder < 0 ? 'chip-none' : `chip-${sortOrder % CHIP_COLOURS}`;
}
