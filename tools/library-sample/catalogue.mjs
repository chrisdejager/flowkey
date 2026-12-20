// The made-up music: artists, albums and tracks, each built from the word lists and the seeded generator. A track
// belongs to one of the five rhythms of an Ecstatic Dance wave, which sets its energy and tempo, so a set can rise from
// Flowing to Chaos and come down to Stillness.
import { ADJECTIVES, ENSEMBLES, FINNISH, NOUNS, PREPOSITIONS, REMIX_KINDS, SYLLABLES, VERBS } from './words.mjs';

export const RHYTHMS = ['Flowing', 'Staccato', 'Chaos', 'Lyrical', 'Stillness'];

// Tempo (BPM, within 88–130) and energy per rhythm.
const FEEL = {
  Flowing: { tempo: [96, 112], energy: [0.35, 0.6] },
  Staccato: { tempo: [104, 120], energy: [0.55, 0.78] },
  Chaos: { tempo: [114, 130], energy: [0.72, 0.96] },
  Lyrical: { tempo: [100, 118], energy: [0.42, 0.62] },
  Stillness: { tempo: [88, 100], energy: [0.05, 0.3] },
};
const ARTISTS = 240;
const DAY = 86_400_000;
const YEAR = 365 * DAY;
const WITHOUT_FEATURES = 0.03;

export const capitalize = (text) => text.charAt(0).toUpperCase() + text.slice(1);
const titleCase = (text) => text.split(' ').map(capitalize).join(' ');
const plural = (noun) => {
  if (/(s|sh|ch|x)$/.test(noun)) return `${noun}es`;
  return /[^aeiou]y$/.test(noun) ? `${noun.slice(0, -1)}ies` : `${noun}s`;
};

export function catalogue(rng) {
  const invented = (min = 2, max = 3) => capitalize(Array.from({ length: rng.int(min, max) }, () => rng.pick(SYLLABLES)).join(''));
  const noun = () => rng.pick(NOUNS);
  const adjective = () => rng.pick(ADJECTIVES);

  const artistName = () =>
    rng.weighted(
      [
        () => `${invented()} ${invented()}`,
        () => invented(2, 4),
        () => titleCase(`${adjective()} ${noun()}`),
        () => `The ${titleCase(`${adjective()} ${plural(noun())}`)}`,
        () => `${invented()} ${rng.pick(ENSEMBLES)}`,
        () => `${invented(2, 2)} & ${invented(2, 2)}`,
        () => invented().toLowerCase(),
        () => titleCase(`${noun()} ${noun()}`),
      ],
      [30, 18, 12, 5, 8, 6, 5, 6],
    )();

  const artists = [];
  const artistNames = new Set();
  while (artists.length < ARTISTS) {
    const name = artistName();
    if (artistNames.has(name.toLowerCase())) continue;
    artistNames.add(name.toLowerCase());
    // A handful of artists dominate a DJ's library: the first ones in the list are picked far more often.
    artists.push({ id: rng.id(), name, home: rng.pick(RHYTHMS), albums: [], weight: 1 / (artists.length + 3) });
  }
  // An artist, most likely one whose music is mostly of this rhythm.
  const pickArtist = (rhythm) => {
    const pool = rhythm !== undefined && rng.chance(0.6) ? artists.filter((a) => a.home === rhythm) : artists;
    return rng.weighted(pool, pool.map((a) => a.weight));
  };

  const trackTitle = () =>
    rng.weighted(
      [
        () => titleCase(noun()),
        () => titleCase(`${adjective()} ${noun()}`),
        () => titleCase(`${noun()} ${noun()}`),
        () => titleCase(`${rng.pick(VERBS)} ${rng.pick(PREPOSITIONS)} the ${noun()}`),
        () => `${titleCase(noun())} of the ${titleCase(plural(noun()))}`,
        () => capitalize(rng.pick(FINNISH)),
        () => capitalize(`${rng.pick(FINNISH)} ja ${rng.pick(FINNISH)}`),
        () => invented(2, 4),
        () => `${titleCase(rng.pick(VERBS))}, ${titleCase(rng.pick(VERBS))}`,
      ],
      [14, 20, 8, 10, 6, 8, 3, 10, 2],
    )();

  const albumName = () =>
    rng.weighted(
      [
        () => titleCase(`${adjective()} ${plural(noun())}`),
        () => `Songs for the ${titleCase(noun())}`,
        () => invented(2, 4),
        () => `${titleCase(noun())} EP`,
        () => capitalize(rng.pick(FINNISH)),
      ],
      [10, 3, 5, 4, 3],
    )();

  const isrcs = new Set();
  const isrc = (year) => {
    for (;;) {
      const registrant = Array.from({ length: 3 }, () => rng.pick('ABCDEFGHJKLMNPQRSTUVWXYZ0123456789')).join('');
      const code = `XX${registrant}${String(year % 100).padStart(2, '0')}${String(rng.int(0, 99_999)).padStart(5, '0')}`;
      if (!isrcs.has(code)) {
        isrcs.add(code);
        return code;
      }
    }
  };

  // A release date at least two weeks before `latest` and at most nine years, as Spotify writes it: mostly a day,
  // now and then only a year or a month.
  const releaseBefore = (latest) => {
    const time = latest - rng.int(14 * DAY, 9 * YEAR);
    const iso = new Date(time).toISOString();
    const precision = rng.weighted([10, 4, 7], [95, 4, 1]);
    return { time, date: iso.slice(0, precision) };
  };

  // Exportify's audio features, or none (about 3% of the tracks): Spotify found no key and tempo.
  const features = (rhythm, always) => {
    if (!always && rng.chance(WITHOUT_FEATURES)) return null;
    const feel = FEEL[rhythm];
    const energy = rng.decimal(...feel.energy);
    return {
      danceability: rng.decimal(0.3, 0.9),
      energy,
      key: String(rng.int(0, 11)),
      loudness: (-18 + 12 * Number(energy) - rng.next()).toFixed(3),
      mode: String(rng.int(0, 1)),
      speechiness: rng.decimal(0.02, 0.12),
      acousticness: rng.decimal(0.05, 1 - Number(energy) / 2),
      instrumentalness: rng.decimal(0, 0.95),
      liveness: rng.decimal(0.05, 0.35),
      valence: rng.decimal(0.05, 0.9),
      tempo: rng.decimal(...feel.tempo),
      timeSignature: rng.chance(0.05) ? '3' : '4',
    };
  };

  // An album of the artist released before `latest` with room for another track, or a new one.
  const albumOf = (artist, latest) => {
    const fitting = artist.albums.filter((a) => a.released.time < latest && a.tracks < 12);
    if (fitting.length > 0 && rng.chance(0.7)) return rng.pick(fitting);
    const album = { id: rng.id(), name: albumName(), artists: [artist], released: releaseBefore(latest), tracks: 0 };
    artist.albums.push(album);
    return album;
  };

  // A new track of the rhythm, first added to the library at `latest` (ms), so it was released before that. A case
  // the previews show passes its title or artists, and `withFeatures` when it must have a key.
  const track = ({ rhythm, latest, title = trackTitle(), artists, withFeatures = false }) => {
    const main = pickArtist(rhythm);
    const credited = artists ?? [main];
    if (artists === undefined && rng.chance(0.2)) {
      const featured = pickArtist();
      if (featured !== main) credited.push(featured);
    }
    let name = title;
    let single = rng.chance(0.6);
    if (artists === undefined && rng.chance(0.08)) {
      const remixer = pickArtist();
      name = `${title} - ${remixer.name} ${rng.pick(['Remix', 'Rework', 'Edit'])}`;
      if (!credited.includes(remixer)) credited.push(remixer);
      single = true;
    } else if (rng.chance(0.04)) {
      name = `${title} - ${rng.pick(REMIX_KINDS)}`;
    }
    const singleName = name === title ? title : `${title} (Remixes)`;
    const album = single
      ? { id: rng.id(), name: singleName, artists: credited, released: releaseBefore(latest), tracks: 0 }
      : albumOf(credited[0], latest);
    album.tracks += 1;
    const long = rhythm === 'Stillness' ? 60_000 : 0;
    return {
      id: rng.id(),
      name,
      artists: credited,
      album,
      trackNumber: album.tracks,
      duration: rng.int(200_000 + long, 480_000 + long),
      explicit: rng.chance(0.01),
      popularity: Math.floor(rng.next() * rng.next() * 75),
      isrc: isrc(Number(album.released.date.slice(0, 4))),
      features: features(rhythm, withFeatures),
      rhythm,
      released: album.released.time,
      favourite: rng.chance(0.25),
    };
  };

  // The same recording under a second Spotify id: the album version of a single, with the same ISRC.
  const twin = (original) => {
    const album = albumOf(original.artists[0], original.released + DAY);
    album.tracks += 1;
    return { ...original, id: rng.id(), album, trackNumber: album.tracks, favourite: false };
  };

  return {
    track,
    twin,
    rhythm: () => rng.pick(RHYTHMS),
    commaTitle: () => `${titleCase(noun())}, ${titleCase(`${adjective()} ${noun()}`)}`,
    // An artist whose name holds a comma, which Exportify writes as "\,".
    commaArtist: () => ({ id: rng.id(), name: `${invented()}, the ${titleCase(noun())}`, home: 'Stillness', albums: [], weight: 0 }),
    artist: pickArtist,
  };
}
