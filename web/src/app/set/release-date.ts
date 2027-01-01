/**
 * How a release date reads in a list of tracks. Pure. A date comes as precise as the source gives it: "2019", "2019-03"
 * or "2019-03-15" (`Suggestion.released`).
 */

/** With its month when it came out in the last twelve months, so new music stands out: "Nov 2026"; else its year: "2019". */
export function releasedText(released: string, today: Date = new Date()): string {
  const [year, month] = released.split('-').map(Number);
  const monthsAgo = (today.getFullYear() - year) * 12 + today.getMonth() + 1 - month;
  // Without a month this is NaN, which is not recent: a year alone stays a year.
  return monthsAgo < 12 ? written(released, 'en', { month: 'short', year: 'numeric' }) : String(year);
}

/** All the source says: "15 November 2026", "November 2026" or "2026". */
export function releasedInFull(released: string): string {
  const parts = released.split('-').length;
  return written(released, 'en-GB', { year: 'numeric', month: parts > 1 ? 'long' : undefined, day: parts > 2 ? 'numeric' : undefined });
}

/** A date without a time is read as UTC, so it is written in UTC too. */
function written(released: string, locale: string, parts: Intl.DateTimeFormatOptions): string {
  return new Date(released).toLocaleDateString(locale, { ...parts, timeZone: 'UTC' });
}
