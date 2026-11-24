/**
 * How a match relates to the selected track, as the Suggestions table shows it next to key and BPM. Pure: the
 * matching rules themselves live in the API (CamelotKey, Bpm); this only describes the result.
 */

/** "=" same key, "+1" / "−1" one step up or down the wheel (12 borders 1), "A↔B" the other letter. */
export function keyRelation(selected: string, match: string): string {
  const [selectedNumber, selectedLetter] = camelot(selected);
  const [matchNumber, matchLetter] = camelot(match);
  if (selectedLetter !== matchLetter) {
    return 'A↔B';
  }
  const step = (matchNumber - selectedNumber + 12) % 12;
  return step === 0 ? '=' : step === 1 ? '+1' : '−1';
}

/** The BPM difference rounded to whole beats: "±0", "+5", "−6". */
export function bpmDifference(selected: number, match: number): string {
  const difference = Math.round(match - selected);
  return difference > 0 ? `+${difference}` : difference < 0 ? `−${-difference}` : '±0';
}

function camelot(code: string): readonly [number, string] {
  return [Number.parseInt(code, 10), code.slice(-1)];
}
