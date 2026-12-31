/**
 * How a match relates to the selected track, as a row of Suggestions shows it under key and BPM, and how the
 * matches were chosen; and what a search in the DJ's library found. Pure: the matching rules themselves live in the API (CamelotKey, Bpm); this only describes the result.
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

/** How many matches there are and how they were chosen: "12 matches in key, within 10 BPM". */
export function matchSummary(count: number, bpm: { readonly low: number; readonly high: number }): string {
  return `${count} ${count === 1 ? 'match' : 'matches'} in key, within ${Math.round((bpm.high - bpm.low) / 2)} BPM`;
}

/** How many tracks a search found, and that only the newest are shown when there are more: "The newest 50 of 1,841 tracks, …". */
export function searchSummary(shown: number, total: number): string {
  if (total === 0) {
    return 'Nothing found.';
  }
  const tracks = `${total.toLocaleString('en')} ${total === 1 ? 'track' : 'tracks'}, whatever the key and BPM`;
  return shown < total ? `The newest ${shown} of ${tracks}. Type more to narrow it down.` : tracks;
}

function camelot(code: string): readonly [number, string] {
  return [Number.parseInt(code, 10), code.slice(-1)];
}
