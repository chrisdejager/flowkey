// The library as the files of fixtures/library-sample: one CSV per playlist in Exportify's exact format, our
// playlists.csv manifest, extra-playlists.json (ExtraPlaylists) and the README that describes them.
const HEADER = [
  'Track URI', 'Track Name', 'Artist URI(s)', 'Artist Name(s)', 'Album URI', 'Album Name', 'Album Artist URI(s)',
  'Album Artist Name(s)', 'Album Release Date', 'Album Image URL', 'Disc Number', 'Track Number', 'Track Duration (ms)',
  'Track Preview URL', 'Explicit', 'Popularity', 'ISRC', 'Added By', 'Added At', 'Danceability', 'Energy', 'Key',
  'Loudness', 'Mode', 'Speechiness', 'Acousticness', 'Instrumentalness', 'Liveness', 'Valence', 'Tempo',
  'Time Signature',
];
const FEATURES = [
  'danceability', 'energy', 'key', 'loudness', 'mode', 'speechiness', 'acousticness', 'instrumentalness', 'liveness',
  'valence', 'tempo', 'timeSignature',
];

// Exportify quotes every field and doubles a quote inside one.
const quoted = (fields) => fields.map((f) => `"${f.replaceAll('"', '""')}"`).join(',');
// Our manifest quotes only where it must.
const plain = (fields) => fields.map((f) => (/[",\n]/.test(f) ? `"${f.replaceAll('"', '""')}"` : f)).join(',');
const lines = (rows) => rows.map((r) => `${r}\n`).join('');
// Exportify joins artists with ", " and writes a comma inside a name as "\,".
const names = (artists) => artists.map((a) => a.name.replaceAll(',', '\\,')).join(', ');
const uris = (artists) => artists.map((a) => `spotify:artist:${a.id}`).join(', ');
const timestamp = (time) => (time === null ? '' : new Date(time).toISOString().replace(/\.\d{3}Z$/, 'Z'));

function csvRow({ track: t, addedBy, addedAt }) {
  return quoted([
    `spotify:track:${t.id}`, t.name, uris(t.artists), names(t.artists), `spotify:album:${t.album.id}`, t.album.name,
    uris(t.album.artists), names(t.album.artists), t.album.released.date, '', '1', String(t.trackNumber),
    String(t.duration), '', String(t.explicit), String(t.popularity), t.isrc, addedBy, timestamp(addedAt),
    ...FEATURES.map((f) => (t.features === null ? '' : t.features[f])),
  ]);
}

function extraJson(playlists) {
  const item = (i) => `        { ${Object.entries(i).map(([key, value]) => `${JSON.stringify(key)}: ${JSON.stringify(value)}`).join(', ')} }`;
  const playlist = (p) => [
    '    {',
    `      "id": ${JSON.stringify(p.id)},`,
    `      "name": ${JSON.stringify(p.name)},`,
    `      "editable": ${p.editable},`,
    '      "items": [',
    p.items.map(item).join(',\n'),
    '      ]',
    '    }',
  ].join('\n');
  return `{\n  "playlists": [\n${playlists.map(playlist).join(',\n')}\n  ]\n}\n`;
}

const range = (values) => {
  const [min, max] = [Math.min(...values), Math.max(...values)];
  return min === max ? String(min) : `${min}–${max}`;
};
const title = (track) => `"${track.name}"`;

function readme({ playlists, extra, cases }) {
  const ofKind = (kind) => playlists.filter((p) => p.kind === kind);
  const [liked] = ofKind('liked');
  const sets = ofKind('set');
  const rhythm = ofKind('rhythm');
  const followed = ofKind('followed');
  const others = ofKind('other');
  const exported = playlists.length - 1;
  const readOnly = playlists.filter((p) => !p.editable).length;
  const tracks = new Set(playlists.flatMap((p) => p.rows.map((r) => r.track)));
  const withoutFeatures = [...tracks].filter((t) => t.features === null).length;
  const sizes = (list) => range(list.map((p) => p.rows.length));
  const years = liked.rows.map((r) => new Date(r.addedAt).getUTCFullYear());
  const [greyed] = extra;

  return `# Library sample (made up, real-shaped)

Written by \`tools/library-sample\` (\`make library-sample\`): edit the generator, not these files. A made-up DJ library
in the format of an Exportify "Export all", so the previews look like a real Ecstatic Dance DJ's library: many
playlists with messy names, a few large ones, followed ones she can't edit. Every title, artist, album, ISRC and
Spotify id is made up, built from word lists and invented syllables with a seeded random generator, so the same code
always writes the same bytes. Same format as \`../exportify-sample\` (see its README); tests use that one, not this.

- \`liked_songs.csv\`: ${liked.rows.length} Liked songs, added over ${range(years)}, oldest first.
- ${sets.length} Friday sets (\`${sets[0].name}\` … \`${sets.at(-1).name}\`), ${sizes(sets)} tracks each. Each is a wave:
  Flowing, Staccato, Chaos, Lyrical, Stillness, so a slow start, a peak and stillness at the end.
- ${rhythm.length} rhythm playlists for 2025 and 2026 (Chaos, Flowing, Lyrical, Staccato, Stillness), ${sizes(rhythm)} tracks: the
  label playlists. The sets take most of their tracks from them, so tracks recur across sets and rhythm playlists,
  and a handful of artists dominate.
- ${followed.length} followed playlists of other curators (${sizes(followed)} tracks), plus ${others.length} other playlists of ${sizes(others)}
  tracks: ${sets.length} + ${rhythm.length} + ${followed.length} + ${others.length} = ${exported}. The ${readOnly} whose rows were all added by someone else
  are read-only (\`Editable\` false in \`playlists.csv\`).
- Plus one set, \`${greyed.name}\` in \`extra-playlists.json\` (${exported + extra.length} in all): an export cannot hold
  local files, episodes or tracks Spotify removed, so this set shows slice 8's greyed rows in the previews. Seven
  tracks of \`${cases.casesSet.file}\`, with a local file (her voice memo), an episode and a removed track, each between two of
  them. \`flowkey:fake-source:seed\` adds it after the import (\`ExtraPlaylists\`, which names its shape); it is
  read-only in the app, as every playlist with such entries.
- Cases on purpose:
  - ${title(cases.duplicate)} twice in \`${cases.casesSet.name}\`;
  - ${title(cases.twin)} in that set under a second Spotify id with the same ISRC as in a rhythm playlist (the same
    recording on another release), and one more such pair in the Liked songs;
  - a row without Added At in \`${cases.noAddedAt.name}\`;
  - ${title(cases.comma)}, with a comma in its title and two artists;
  - ${title(cases.noBpm)}, without BPM;
  - ${title(cases.escaped)}, by an artist with a comma in the name (Exportify writes it \`\\,\`);
  - ${withoutFeatures} of the ${tracks.size} tracks without key and BPM (about 3%).
- Her user id is \`spotify:user:fixturedj\`, other users \`spotify:user:curatorN\`. No album art and no preview URLs.
- Key, mode and tempo are made up too: energy and tempo follow the track's rhythm (88–130 BPM).
- Playlist names come from the file names (Exportify loses the real name): underscores become spaces, a date name
  \`10_1_2025\` becomes \`10.1.2025\`.
- \`make library-sample-check\` (part of \`make quality\`) fails when these files differ from what the generator writes.
`;
}

export function libraryFiles(library) {
  const files = new Map();
  for (const p of library.playlists) files.set(p.file, lines([quoted(HEADER), ...p.rows.map(csvRow)]));
  const manifest = library.playlists.map((p) => plain([p.file, p.name, String(p.editable)]));
  files.set('playlists.csv', lines([plain(['File', 'Name', 'Editable']), ...manifest]));
  files.set('extra-playlists.json', extraJson(library.extra));
  files.set('README.md', readme(library));
  return files;
}
