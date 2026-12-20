// The whole made-up library: which tracks are in which playlist, who added them and when. The shape follows a real
// Ecstatic Dance DJ's library (fixtures/library-sample/README.md, which files.mjs writes from this): her Liked songs,
// Friday sets that draw on her rhythm playlists, followed playlists of other curators and many small ones.
import { RHYTHMS, catalogue } from './catalogue.mjs';
import { CURATED } from './words.mjs';
import { fileOf, nameOfFile, playlistName } from './names.mjs';
import { random } from './random.mjs';

export const DJ = 'spotify:user:fixturedj';
const curator = (n) => `spotify:user:curator${n}`;
const DAY = 86_400_000;
const HOUR = 3_600_000;

const SET_DATES = [[2025, 1, 10], [2025, 1, 17], [2025, 4, 11], [2025, 9, 5], [2025, 9, 12], [2025, 9, 19], [2026, 1, 23]];
// The set with the cases (a track twice, a second id of one recording) and the greyed-rows set made of its tracks.
const CASES_SET = '12_9_2025.csv';
export const GREYED_SET = { id: 'perjantaitanssit_26_9_2025', name: 'Perjantaitanssit 26.9.2025' };
// Each rhythm's share of a set, in the order of the wave.
const WAVE = { Flowing: 0.22, Staccato: 0.2, Chaos: 0.2, Lyrical: 0.18, Stillness: 0.2 };
const RHYTHM_YEARS = { 2025: [Date.UTC(2025, 0, 2), Date.UTC(2025, 11, 30)], 2026: [Date.UTC(2026, 0, 2), Date.UTC(2026, 10, 25)] };
const LIKED = { count: 300, from: Date.UTC(2014, 1, 3), to: Date.UTC(2026, 10, 20) };
const OTHERS = 138;
const FOLLOWED = 3;
const OTHERS_READ_ONLY = 10;
const OLDEST_OTHER = Date.UTC(2015, 0, 1);

export function buildLibrary(seed) {
  const rng = random(seed);
  const music = catalogue(rng);
  const row = (track, addedBy, addedAt) => ({ track, addedBy, addedAt });
  const atTime = (day) => day + rng.int(8 * HOUR, 23 * HOUR);
  // A moment between `from` and `to`, after the track came out.
  const addedIn = (track, from, to) => {
    const start = Math.max(from, track.released + DAY);
    return atTime(start + rng.int(0, Math.max(0, to - start)));
  };
  // Tracks she already has, released before `time`, favourites more likely: a DJ plays her classics again.
  const known = (tracks, time, exclude = new Set()) => {
    const fitting = tracks.filter((t) => t.released < time - DAY && !exclude.has(t));
    return fitting.length === 0 ? null : rng.weighted(fitting, fitting.map((t) => (t.favourite ? 5 : 1)));
  };

  // The cases the previews show, placed in the rhythm playlists of 2025 and in the cases set.
  const early2025 = Date.UTC(2025, 1, 1);
  const first = music.artist('Staccato');
  let second = music.artist();
  while (second === first) second = music.artist();
  const comma = music.track({
    rhythm: 'Staccato', latest: early2025, title: music.commaTitle(), artists: [first, second], withFeatures: true,
  });
  const noBpm = music.track({ rhythm: 'Flowing', latest: early2025, withFeatures: true });
  noBpm.features = { ...noBpm.features, tempo: '' };
  const escaped = music.track({ rhythm: 'Stillness', latest: early2025, artists: [music.commaArtist(), music.artist('Stillness')] });
  const seeded = { Staccato: [comma], Flowing: [noBpm], Stillness: [escaped] };

  const rhythmPlaylists = [];
  const pools = { 2025: {}, 2026: {} };
  for (const year of [2025, 2026]) {
    for (const rhythm of RHYTHMS) {
      const [from, to] = RHYTHM_YEARS[year];
      // 2026 keeps her favourites of 2025 and a few more.
      const carried = year === 2026
        ? rng.shuffled(pools[2025][rhythm]).filter((t) => t.favourite || rng.chance(0.15))
        : seeded[rhythm] ?? [];
      const size = Math.max(rng.int(45, 165), carried.length + 10);
      const tracks = [...carried];
      while (tracks.length < size) tracks.push(music.track({ rhythm, latest: rng.int(from, to) }));
      pools[year][rhythm] = tracks;
      const rows = tracks.map((t) => row(t, DJ, addedIn(t, from, to)));
      rows.sort((a, b) => a.addedAt - b.addedAt);
      rhythmPlaylists.push({ file: `${rhythm.toLowerCase()}_${year}.csv`, editable: true, kind: 'rhythm', rows });
    }
  }
  rhythmPlaylists.sort((a, b) => (a.file < b.file ? -1 : 1));

  const cases = {};
  const sets = SET_DATES.map(([year, month, day]) => {
    const time = Date.UTC(year, month - 1, day);
    const file = `${day}_${month}_${year}.csv`;
    const pool = (rhythm) => (year === 2026 ? [...pools[2026][rhythm], ...pools[2025][rhythm]] : pools[2025][rhythm]);
    // 32–72 tracks, so the rounding of the segments and the cases set's duplicate stay within 30–75.
    const size = rng.int(32, 72);
    const tracks = [];
    let lyricalStart = 0;
    const avoid = new Set();
    for (const rhythm of RHYTHMS) {
      if (rhythm === 'Lyrical') lyricalStart = tracks.length;
      const segment = [];
      const count = Math.round(size * WAVE[rhythm]);
      if (file === CASES_SET && rhythm === 'Lyrical') {
        // The same recording under a second id: her rhythm playlist has one release, this set another.
        const original = known(pool(rhythm).filter((t) => t.features !== null), time);
        avoid.add(original);
        cases.twin = music.twin(original);
        segment.push(cases.twin);
      }
      if (file === CASES_SET && seeded[rhythm] !== undefined) segment.push(...seeded[rhythm]);
      while (segment.length < count) {
        const old = rng.chance(0.75) ? known(pool(rhythm), time, new Set([...tracks, ...segment, ...avoid])) : null;
        segment.push(old ?? music.track({ rhythm, latest: time - 7 * DAY }));
      }
      // Within a segment the energy rises towards the peak and sinks after it.
      const energy = (t) => Number(t.features?.energy ?? 0.5);
      segment.sort((a, b) => (RHYTHMS.indexOf(rhythm) <= 2 ? energy(a) - energy(b) : energy(b) - energy(a)));
      tracks.push(...segment);
    }
    if (file === CASES_SET) {
      // A track she added twice by mistake, three places after the first.
      cases.duplicate = tracks.slice(lyricalStart).find((t) => t !== cases.twin);
      tracks.splice(tracks.indexOf(cases.duplicate) + 3, 0, cases.duplicate);
    }
    const rows = tracks.map((t) => row(t, DJ, atTime(time - rng.int(1, 7) * DAY)));
    return { file, editable: true, kind: 'set', rows };
  });

  // The tracks of her sets and rhythm playlists, which turn up again in the other playlists and her Liked songs.
  const core = [...new Set([...rhythmPlaylists, ...sets].flatMap((p) => p.rows.map((r) => r.track)))];
  // `count` rows from `time` on, a day or less apart; `mix` is the share of tracks from `core`.
  const fill = (count, time, addedBy, mix) => {
    const tracks = [];
    while (tracks.length < count) {
      const old = rng.chance(mix) ? known(core, time, new Set(tracks)) : null;
      tracks.push(old ?? music.track({ rhythm: music.rhythm(), latest: time }));
    }
    let day = time;
    return tracks.map((t) => {
      day += rng.int(0, 1) * DAY;
      return row(t, addedBy, atTime(day));
    });
  };

  const followed = CURATED.slice(0, FOLLOWED).map((name, i) => {
    const typed = name.toLowerCase();
    const since = rng.int(Date.UTC(2020, 0, 1), Date.UTC(2025, 5, 1));
    return { file: fileOf(typed), editable: false, kind: 'followed', rows: fill(40, since, curator(i + 1), 0.2) };
  });

  // No two playlists with the same name, and none with the greyed-rows set's name or id (its file name, were it one).
  const taken = new Set([...sets, ...rhythmPlaylists, ...followed].map((p) => nameOfFile(p.file).toLowerCase()));
  taken.add(GREYED_SET.name.toLowerCase());
  taken.add(nameOfFile(`${GREYED_SET.id}.csv`).toLowerCase());
  const curated = (n) => ({ file: fileOf(CURATED[FOLLOWED + n].toLowerCase()), time: rng.int(OLDEST_OTHER, Date.UTC(2026, 6, 1)) });
  const others = [];
  while (others.length < OTHERS) {
    const readOnly = others.length < OTHERS_READ_ONLY;
    const { file, time } = readOnly ? curated(others.length) : playlistName(rng);
    const name = nameOfFile(file).toLowerCase();
    if (taken.has(name)) continue;
    taken.add(name);
    const size = rng.chance(0.6) ? 8 : rng.int(1, 7);
    const addedBy = readOnly ? curator(FOLLOWED + 1 + (others.length % 6)) : DJ;
    others.push({ file, editable: !readOnly, kind: 'other', rows: fill(size, time, addedBy, 0.45) });
  }
  others.sort((a, b) => (a.file < b.file ? -1 : 1));
  // Spotify has no Added At for some rows of old playlists.
  const oldest = others.filter((p) => p.editable && p.rows.length > 1).reduce((a, b) => (b.rows[0].addedAt < a.rows[0].addedAt ? b : a));
  oldest.rows[0] = { ...oldest.rows[0], addedAt: null };
  cases.noAddedAt = oldest;

  const likedTracks = new Set();
  const likedRows = Array.from({ length: LIKED.count }, (_, i) => {
    const time = LIKED.from + Math.floor((i * (LIKED.to - LIKED.from)) / (LIKED.count - 1));
    let t = rng.chance(0.4) ? known(core, time, likedTracks) : null;
    if (i === 200) t = music.twin(known(core.filter((c) => c.features !== null), time));
    t ??= music.track({ rhythm: music.rhythm(), latest: time });
    likedTracks.add(t);
    return row(t, '', time + rng.int(0, 20 * HOUR));
  });
  const liked = { file: 'liked_songs.csv', name: 'Liked Songs', editable: true, kind: 'liked', rows: likedRows };

  const playlists = [liked, ...sets, ...rhythmPlaylists, ...followed, ...others];
  for (const p of playlists) p.name ??= nameOfFile(p.file);
  const casesSet = sets.find((s) => s.file === CASES_SET);
  return {
    playlists,
    extra: [greyedSet(casesSet)],
    cases: { ...cases, comma, noBpm, escaped, casesSet },
  };
}

// The set the export cannot hold: seven tracks of the cases set with a local file, an episode and a track Spotify
// removed, each between two of them (slice 8's greyed rows).
function greyedSet(set) {
  const [a, b, c, d, e, f, g] = [...new Set(set.rows.map((r) => r.track))];
  const track = (t) => ({ track: t.id });
  return {
    ...GREYED_SET,
    editable: true,
    items: [
      track(a),
      { other: 'local_file', name: 'Opening words (voice memo)', by: 'Fixture DJ' },
      track(b),
      track(c),
      { other: 'episode', name: 'Arriving in the body: a short guided breath', by: 'Moving Stillness' },
      track(d),
      track(e),
      { other: 'unavailable' },
      track(f),
      track(g),
    ],
  };
}
