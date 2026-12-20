// Names of the small playlists, as messy as a real DJ's: dates in every format, "(1)" copies, warm-ups, backup lists,
// Finnish and English words, Camelot notes. Exportify names a playlist's file after it (lowercase, spaces become
// underscores) and loses the name itself, so the manifest's name is read back from the file name.
import { capitalize } from './catalogue.mjs';
import { ADJECTIVES, DANCES, KEY_MOODS, MONTHS, MOODS, NOUNS, RHYTHM_SHORT, WARM_UPS, WORK_WORDS } from './words.mjs';

const DAY = 86_400_000;

// Camelot code → key name: 8A is A minor, 8B C major, one step clockwise a fifth up.
const MINOR = ['g# minor', 'd# minor', 'a# minor', 'f minor', 'c minor', 'g minor', 'd minor', 'a minor', 'e minor', 'b minor', 'f# minor', 'c# minor'];
const MAJOR = ['b major', 'f# major', 'db major', 'ab major', 'eb major', 'bb major', 'f major', 'c major', 'g major', 'd major', 'a major', 'e major'];

// "10_1_2025.csv" → "10.1.2025"; "warming_up_ (1).csv" → "Warming up  (1)".
export function nameOfFile(file) {
  const base = file.replace(/\.csv$/, '');
  return /^\d{1,2}_\d{1,2}_\d{4}$/.test(base) ? base.replaceAll('_', '.') : capitalize(base.replaceAll('_', ' ').trim());
}

export const fileOf = (typed) => `${typed.replaceAll(' ', '_').replaceAll('.', '_')}.csv`;

// A playlist name as she typed it, with the date its tracks were added around (ms).
export function playlistName(rng) {
  const time = rng.int(Date.UTC(2016, 0, 1), Date.UTC(2026, 10, 20));
  const date = new Date(time);
  const d = date.getUTCDate();
  const m = date.getUTCMonth() + 1;
  const yyyy = date.getUTCFullYear();
  const pad = (n) => String(n).padStart(2, '0');
  const yy = pad(yyyy % 100);
  const dm = rng.weighted([`${d} ${m}`, `${d} ${m} ${yy}`, `${d} ${m} ${yyyy}`, `${pad(d)} ${pad(m)} ${yy}`], [10, 4, 5, 1]);
  const n = rng.int(1, 9);
  const camelot = rng.int(1, 12);
  const minor = rng.chance(0.5);
  const moods = rng.shuffled(KEY_MOODS).slice(0, 3).join(' ');

  const typed = rng.weighted(
    [
      () => `${d}.${m}.${yyyy}`,
      () => `${d} ${m}`,
      () => `${rng.pick(WARM_UPS)} ${dm}`,
      () => `${rng.pick(DANCES)} ${dm}`,
      () => `${rng.pick(WORK_WORDS)} ${dm}`,
      () => `${dm} ${rng.pick(WORK_WORDS)}`,
      () => `${rng.pick(DANCES)} ${d} ${m} ${yyyy} worklist`,
      () => `${rng.pick(WARM_UPS)} ${rng.pick([...WORK_WORDS, 'list'])}`,
      () => `${rng.pick(WARM_UPS)} vara ${rng.pick(['a', 'b', 'c'])}`,
      () => rng.pick(MOODS),
      () => `${rng.pick(MOODS)} ${yyyy}`,
      () => `${rng.pick(MOODS)} ${n}`,
      () => `${camelot}${minor ? 'a' : 'b'} - ${(minor ? MINOR : MAJOR)[camelot - 1]} - ${moods}`,
      () => `${rng.pick(RHYTHM_SHORT)} ${n}`,
      () => `${rng.pick(RHYTHM_SHORT)}${n}`,
      () => `${rng.pick(RHYTHM_SHORT)} ${yyyy}`,
      () => `${rng.pick(DANCES)} ${MONTHS[m - 1]} ${d}`,
      () => `${MONTHS[m - 1]} ${yyyy}`,
      () => `${rng.pick(ADJECTIVES)} ${rng.pick(NOUNS)}`,
      () => `the ${rng.pick(NOUNS)} of the ${rng.pick(NOUNS)}`,
      () => `${yyyy} nr ${n}`,
    ],
    [6, 5, 12, 10, 4, 3, 3, 3, 2, 10, 4, 4, 1.5, 3, 2, 2, 3, 2, 5, 2, 2],
  )();
  // Now and then a copy ("(1)") or a name typed with a space at the end, which leaves "_" in the file name.
  const copy = rng.chance(0.08) ? ` (${rng.int(1, 9)})` : '';
  const trailing = copy === '' && rng.chance(0.04) ? ' ' : '';
  const nearby = time - rng.int(0, 6) * DAY;
  return { file: `${fileOf(typed + trailing).slice(0, -4)}${copy}.csv`, time: nearby };
}
