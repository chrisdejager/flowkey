// The generated sample library, read back as the importer reads it (ExportifyImporter, ExtraPlaylists): the shape the
// previews rely on, the cases they show, and nothing real in it.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseCsv, records } from './parse-csv.mjs';
import { libraryFiles } from './files.mjs';
import { buildLibrary } from './library.mjs';
import { SEED, sampleFiles } from './sample.mjs';

const EXPORTIFY_HEADER = [
  'Track URI', 'Track Name', 'Artist URI(s)', 'Artist Name(s)', 'Album URI', 'Album Name', 'Album Artist URI(s)',
  'Album Artist Name(s)', 'Album Release Date', 'Album Image URL', 'Disc Number', 'Track Number', 'Track Duration (ms)',
  'Track Preview URL', 'Explicit', 'Popularity', 'ISRC', 'Added By', 'Added At', 'Danceability', 'Energy', 'Key',
  'Loudness', 'Mode', 'Speechiness', 'Acousticness', 'Instrumentalness', 'Liveness', 'Valence', 'Tempo',
  'Time Signature',
];
const TRACK_COLUMNS = EXPORTIFY_HEADER.filter((name) => name !== 'Added By' && name !== 'Added At');
const DJ = 'spotify:user:fixturedj';
const SET_NAMES = ['10.1.2025', '17.1.2025', '11.4.2025', '5.9.2025', '12.9.2025', '19.9.2025', '23.1.2026'];
const RHYTHMS = ['Chaos', 'Flowing', 'Lyrical', 'Staccato', 'Stillness'];

const files = sampleFiles();
const manifest = records(files.get('playlists.csv'));
const rowsOf = (file) => records(files.get(file));
const playlists = manifest.map((entry) => ({ ...entry, rows: rowsOf(entry.File) }));
const sets = playlists.filter((p) => SET_NAMES.includes(p.Name));
const rhythmPlaylists = playlists.filter((p) => /^(Chaos|Flowing|Lyrical|Staccato|Stillness) 202[56]$/.test(p.Name));
const liked = playlists.find((p) => p.File === 'liked_songs.csv');
const exported = playlists.filter((p) => p !== liked);
const readOnly = exported.filter((p) => p.Editable === 'false');
const followed = readOnly.filter((p) => p.rows.length === 40);
const others = exported.filter((p) => !sets.includes(p) && !rhythmPlaylists.includes(p) && !followed.includes(p));
const allRows = playlists.flatMap((p) => p.rows);
const tracks = new Map(allRows.map((row) => [row['Track URI'], row]));
const extra = JSON.parse(files.get('extra-playlists.json'));
const between = (value, min, max) => value >= min && value <= max;
const mean = (values) => values.reduce((sum, v) => sum + v, 0) / values.length;

test('the same seed always writes the same bytes, another seed other ones', () => {
  assert.deepEqual(sampleFiles(), files);
  assert.notDeepEqual(libraryFiles(buildLibrary(SEED + 1)).get('liked_songs.csv'), files.get('liked_songs.csv'));
});

test('the manifest lists every CSV once, Liked songs first, and nothing else', () => {
  assert.equal(files.get('playlists.csv').split('\n')[0], 'File,Name,Editable');
  const csvFiles = [...files.keys()].filter((name) => name.endsWith('.csv') && name !== 'playlists.csv');
  assert.deepEqual([...manifest.map((p) => p.File)].sort(), csvFiles.sort());
  assert.equal(new Set(manifest.map((p) => p.File)).size, manifest.length);
  assert.deepEqual(manifest[0], { File: 'liked_songs.csv', Name: 'Liked Songs', Editable: 'true' });
  assert.deepEqual([...files.keys()].filter((name) => !name.endsWith('.csv')).sort(), ['README.md', 'extra-playlists.json']);
});

test('158 playlists in the export: 7 sets, 10 rhythm playlists, 3 followed, 138 others; 13 read-only', () => {
  assert.equal(exported.length, 158);
  assert.deepEqual(sets.map((p) => p.Name), SET_NAMES);
  assert.deepEqual(
    rhythmPlaylists.map((p) => p.Name).sort(),
    RHYTHMS.flatMap((r) => [`${r} 2025`, `${r} 2026`]).sort(),
  );
  assert.equal(followed.length, 3);
  assert.equal(others.length, 138);
  assert.equal(readOnly.length, 13);
  assert.ok(followed.every((p) => p.Editable === 'false'));
});

test('track counts: 300 Liked songs, sets 30–75, rhythm playlists 40–170, others 1–8', () => {
  assert.equal(liked.rows.length, 300);
  for (const p of sets) assert.ok(between(p.rows.length, 30, 75), `${p.Name}: ${p.rows.length}`);
  for (const p of rhythmPlaylists) assert.ok(between(p.rows.length, 40, 170), `${p.Name}: ${p.rows.length}`);
  for (const p of others) assert.ok(between(p.rows.length, 1, 8), `${p.Name}: ${p.rows.length}`);
});

test('Liked songs were added over 2014–2026, oldest first, by nobody in particular', () => {
  const added = liked.rows.map((row) => row['Added At']);
  assert.deepEqual([...added].sort(), added);
  assert.ok(added[0].startsWith('2014-'));
  assert.ok(added.at(-1).startsWith('2026-'));
  assert.ok(liked.rows.every((row) => row['Added By'] === ''));
});

test('every CSV has Exportify\'s exact header and every row its 31 columns', () => {
  for (const p of playlists) {
    const [header, ...rows] = parseCsv(files.get(p.File));
    assert.deepEqual(header, EXPORTIFY_HEADER, p.File);
    assert.ok(rows.every((row) => row.length === EXPORTIFY_HEADER.length), p.File);
  }
});

test('every value parses as the importer reads it', () => {
  for (const row of allRows) {
    assert.match(row['Track URI'], /^spotify:track:[0-9A-Za-z]{22}$/);
    assert.match(row['Album URI'], /^spotify:album:[0-9A-Za-z]{22}$/);
    assert.match(row['Track Duration (ms)'], /^\d+$/);
    assert.match(row['Album Release Date'], /^\d{4}(-\d{2}(-\d{2})?)?$/);
    assert.match(row['Added At'], /^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z)?$/);
    assert.match(row.ISRC, /^XX[A-Z0-9]{3}\d{7}$/);
    assert.match(row.Key, /^(\d|1[01])?$/);
    assert.match(row.Mode, /^[01]?$/);
    assert.equal(row['Album Image URL'], '');
    assert.equal(row['Track Preview URL'], '');
    if (row.Tempo !== '') assert.ok(between(Number(row.Tempo), 88, 130), row.Tempo);
    const artistUris = row['Artist URI(s)'].split(', ');
    assert.ok(artistUris.every((uri) => /^spotify:artist:[0-9A-Za-z]{22}$/.test(uri)));
    // Exportify joins artists with ", " and writes a comma inside a name as "\,".
    assert.equal(row['Artist Name(s)'].split(/(?<!\\),/).length, artistUris.length, row['Artist Name(s)']);
  }
});

test('a track has the same details in every row it is in', () => {
  for (const row of allRows) {
    const first = tracks.get(row['Track URI']);
    for (const column of TRACK_COLUMNS) assert.equal(row[column], first[column], `${row['Track URI']} ${column}`);
  }
});

test('her own playlists hold rows she added; the read-only ones only rows of other users', () => {
  for (const p of exported) {
    const by = new Set(p.rows.map((row) => row['Added By']));
    if (p.Editable === 'true') assert.deepEqual([...by], [DJ], p.Name);
    else assert.ok([...by].every((user) => /^spotify:user:curator\d+$/.test(user)), p.Name);
  }
});

test('the cases the previews show: a track twice in a set, a second id of one recording, a row without Added At', () => {
  assert.ok(sets.some((p) => new Set(p.rows.map((row) => row['Track URI'])).size < p.rows.length));

  const idsPerIsrc = new Map();
  for (const row of tracks.values()) idsPerIsrc.set(row.ISRC, [...(idsPerIsrc.get(row.ISRC) ?? []), row]);
  const twins = [...idsPerIsrc.values()].filter((rows) => rows.length > 1);
  assert.ok(twins.length > 0);
  for (const [one, other] of twins) {
    assert.equal(one['Track Name'], other['Track Name']);
    assert.equal(one['Artist Name(s)'], other['Artist Name(s)']);
  }
  const twinIds = new Set(twins.flat().map((row) => row['Track URI']));
  assert.ok(sets.some((p) => p.rows.some((row) => twinIds.has(row['Track URI']))), 'a set holds a second id');

  assert.ok(allRows.some((row) => row['Added At'] === ''));
});

test('the cases the previews show: a comma in a title with two artists, a track without BPM, about 3% without key and BPM', () => {
  const setTracks = new Set(sets.flatMap((p) => p.rows.map((row) => row['Track URI'])));
  const inASet = [...tracks.values()].filter((row) => setTracks.has(row['Track URI']));
  assert.ok(inASet.some((row) => row['Track Name'].includes(',') && row['Artist URI(s)'].split(', ').length === 2));
  assert.ok(inASet.some((row) => row.Key !== '' && row.Tempo === ''));
  const withoutAny = [...tracks.values()].filter((row) => row.Key === '' && row.Tempo === '');
  assert.ok(between(withoutAny.length / tracks.size, 0.02, 0.045), `${withoutAny.length} of ${tracks.size}`);
});

test('like a real library: tracks recur across sets and rhythm playlists, a handful of artists dominate the sets', () => {
  const setsPerTrack = new Map();
  for (const p of sets) for (const id of new Set(p.rows.map((row) => row['Track URI']))) setsPerTrack.set(id, (setsPerTrack.get(id) ?? 0) + 1);
  assert.ok([...setsPerTrack.values()].filter((count) => count > 1).length >= 30, 'tracks in more than one set');

  const inRhythm = new Set(rhythmPlaylists.flatMap((p) => p.rows.map((row) => row['Track URI'])));
  const setRows = sets.flatMap((p) => p.rows);
  assert.ok(setRows.filter((row) => inRhythm.has(row['Track URI'])).length / setRows.length > 0.5);

  const rowsPerArtist = new Map();
  for (const row of setRows) {
    const artist = row['Artist Name(s)'].split(/(?<!\\),/)[0];
    rowsPerArtist.set(artist, (rowsPerArtist.get(artist) ?? 0) + 1);
  }
  const top = [...rowsPerArtist.values()].sort((a, b) => b - a).slice(0, 8);
  assert.ok(mean(top) / (setRows.length / rowsPerArtist.size) > 4, 'the top artists have far more rows than the average one');
});

test('a set has the arc of an Ecstatic Dance wave: a slow start, a peak, stillness at the end', () => {
  for (const p of sets) {
    const energies = p.rows.map((row) => row.Energy).filter((e) => e !== '').map(Number);
    const fifth = Math.floor(energies.length / 5);
    const start = mean(energies.slice(0, fifth));
    const peak = mean(energies.slice(2 * fifth, 3 * fifth));
    const end = mean(energies.slice(-fifth));
    assert.ok(start < peak && end < start, `${p.Name}: ${start} ${peak} ${end}`);
  }
});

test('playlist names: a date name gets dots, others come from the file name; no two names alike', () => {
  for (const p of exported) {
    const base = p.File.replace(/\.csv$/, '');
    if (/^\d{1,2}_\d{1,2}_\d{4}$/.test(base)) assert.equal(p.Name, base.replaceAll('_', '.'));
    else assert.equal(p.Name.toLowerCase(), base.replaceAll('_', ' ').trim());
  }
  assert.equal(new Set(manifest.map((p) => p.Name.toLowerCase())).size, manifest.length);
});

test('extra-playlists.json: the greyed-rows set, with a local file, an episode and a removed track between tracks of a set', () => {
  assert.equal(extra.playlists.length, 1);
  const [friday] = extra.playlists;
  assert.equal(friday.id, 'perjantaitanssit_26_9_2025');
  assert.equal(friday.name, 'Perjantaitanssit 26.9.2025');
  assert.equal(friday.editable, true);
  assert.deepEqual(friday.items.map((item) => item.other ?? 'track'), [
    'track', 'local_file', 'track', 'track', 'episode', 'track', 'track', 'unavailable', 'track', 'track',
  ]);
  const set = new Set(rowsOf('12_9_2025.csv').map((row) => row['Track URI'].replace('spotify:track:', '')));
  for (const item of friday.items.filter((i) => 'track' in i)) assert.ok(set.has(item.track), item.track);
  assert.ok(!manifest.some((p) => p.File === `${friday.id}.csv`));
});

test('nothing real: no URL in any file', () => {
  for (const [name, content] of files) assert.doesNotMatch(content, /:\/\/|scdn|www\./, name);
});

// Real acts of the scene the word lists could build by accident ("Blue Stone" came out of adjective + noun once).
const REAL_ACTS = [
  'Blue Stone', 'Deep Forest', 'Pale Waves', 'Enigma', 'Karunesh', 'Desert Dwellers', 'Nitin Sawhney', 'Bonobo',
  'Nils Frahm', 'Ólafur Arnalds', 'Tycho', 'Thievery Corporation', 'Beautiful Chorus', 'Ayla Nereo', 'Trevor Hall',
  'East Forest', 'Rising Appalachia', 'Liquid Bloom', 'Slow Meadow', 'Hidden Orchestra', 'Quiet Village', 'Sacred Earth',
  'Kalya Scintilla', 'Poranguí', 'Bluetech', 'Shpongle', 'Emancipator', 'Dirtwire', 'The Polish Ambassador',
  'Random Rab', 'Peia', 'Mose', 'Ott', 'Moby', 'Garth Stevenson', 'Deva Premal', 'Snatam Kaur', 'Ludovico Einaudi',
  'Hammock', 'Burning Spear', 'Nahko', 'Mamuse', 'Bliss n Eso', 'Klangkarussell', 'Acid Pauli', 'Nicola Cruz',
  'Satori', 'Sabo', 'Be Svendsen', 'Ziggy Funk', 'Polo & Pan', 'Bob Moses', 'Gaudi', 'Nightmares on Wax', 'Zero 7',
  'Air', 'Thomas Newman', 'Ásgeir', 'Sigur Rós', 'Hania Rani', 'Kiasmos', 'Rodrigo y Gabriela', 'Tinariwen',
  'Mari Boine', 'Wardruna', 'Heilung', 'Tuuletar', 'Värttinä',
].map((name) => name.toLowerCase());

test('nothing real: no artist, album or playlist named after a known real act', () => {
  const real = new Set(REAL_ACTS);
  const names = new Set([
    ...allRows.flatMap((row) => [
      ...row['Artist Name(s)'].split(/(?<!\\), /), ...row['Album Artist Name(s)'].split(/(?<!\\), /), row['Album Name'],
    ]),
    ...manifest.map((p) => p.Name),
  ].map((name) => name.replaceAll('\\,', ',').toLowerCase()));
  assert.deepEqual([...names].filter((name) => real.has(name)), []);
});

test('the README states the shape it was written from', () => {
  const readme = files.get('README.md');
  assert.match(readme, /made up/i);
  assert.match(readme, /make library-sample/);
  assert.match(readme, /158/);
  assert.match(readme, /159/);
});
