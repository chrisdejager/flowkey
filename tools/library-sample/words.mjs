// Word lists for the made-up library: invented syllables for names, plain English and Finnish words for titles and
// playlists. No real artist, title or playlist name is picked from here; a built name can still match a real one by
// accident, so the lists leave out famous names and nothing in the sample claims to be real. Words that build the name
// of a real act of the scene are left out too (deep, blue, pale, liquid, meadow: "Deep Forest", "Blue Stone", "Pale
// Waves", "Liquid Bloom", "Slow Meadow"); sample.test.mjs checks the names against a list of real acts.

// Syllables an invented name is built from (two or three of them): "Selirami", "Kova", "Anuel".
export const SYLLABLES = [
  'a', 'ka', 'la', 'ma', 'na', 'ra', 'sa', 'ta', 'va', 'ya', 'e', 'ke', 'le', 'me', 'ne', 're', 'se', 'te', 've', 'i',
  'ki', 'li', 'mi', 'ni', 'ri', 'si', 'ti', 'vi', 'o', 'ko', 'lo', 'mo', 'no', 'ro', 'so', 'to', 'vo', 'u', 'ku', 'lu',
  'mu', 'nu', 'ru', 'su', 'tu', 'sha', 'zi', 'an', 'el', 'in', 'or', 'un', 'ar', 'is', 'om', 'dha', 'bel', 'nai', 'thu',
];

export const NOUNS = [
  'river', 'ember', 'moss', 'tide', 'cedar', 'lantern', 'salt', 'willow', 'copper', 'drift', 'echo', 'stone',
  'feather', 'harbor', 'smoke', 'thunder', 'root', 'seed', 'horizon', 'dune', 'canyon', 'orchard', 'ash',
  'bloom', 'lake', 'fern', 'ridge', 'current', 'prayer', 'heartbeat', 'circle', 'spiral', 'mirror', 'ocean', 'dawn',
  'dusk', 'valley', 'forest', 'fire', 'rain', 'wind', 'moon', 'shadow', 'breath', 'pulse', 'wave', 'honey', 'amber',
  'jade', 'coral', 'garden', 'temple', 'threshold', 'lullaby', 'hymn', 'ritual', 'footstep', 'tremor', 'ripple',
  'pine', 'birch', 'marrow', 'tundra', 'glacier', 'lagoon', 'monsoon', 'saffron', 'clay', 'drum', 'bell', 'reed',
  'thread', 'loom', 'compass', 'kettle', 'hearth', 'meteor', 'comet', 'nebula', 'pebble', 'ferry', 'island', 'shore',
];

export const ADJECTIVES = [
  'slow', 'golden', 'quiet', 'wild', 'soft', 'open', 'silver', 'warm', 'endless', 'hidden', 'gentle', 'bright',
  'low', 'hollow', 'distant', 'tender', 'restless', 'sacred', 'barefoot', 'humble', 'velvet', 'rising',
  'falling', 'northern', 'burning', 'sleeping', 'waking', 'green', 'little', 'old', 'early', 'late',
  'secret', 'swaying', 'dusty', 'salty', 'woven', 'spinning', 'circling', 'patient', 'brave', 'ancient', 'tiny',
];

export const VERBS = [
  'carry', 'gather', 'breathe', 'unfold', 'wander', 'return', 'arrive', 'surrender', 'listen', 'remember', 'rise',
  'fall', 'turn', 'shake', 'release', 'follow', 'soften', 'wake', 'sing', 'hold', 'float', 'spin', 'land', 'stay',
];

export const PREPOSITIONS = ['under', 'over', 'into', 'beyond', 'across', 'through', 'beneath', 'towards', 'inside'];

// Finnish words for titles: forest, moon, wind, water, heart, light, path, wave, silence, fire, earth, snow, river…
export const FINNISH = [
  'metsä', 'kuu', 'tuuli', 'vesi', 'sydän', 'valo', 'polku', 'aalto', 'hiljaisuus', 'tuli', 'maa', 'lumi', 'joki',
  'ilta', 'aamu', 'kaipuu', 'unelma', 'sade', 'tähti', 'varjo', 'kevät', 'syksy', 'lintu', 'juuret', 'hengitys',
  'saari', 'rauha', 'liekki', 'sumu', 'kallio',
];

// Words a band name ends with.
export const ENSEMBLES = ['Collective', 'Ensemble', 'Sound System', 'Trio', 'Orchestra', 'Circle', 'Project', 'Choir'];

export const REMIX_KINDS = ['Remix', 'Edit', 'Rework', 'Dub', 'Live', 'Reprise', 'Version'];

// Playlist names, the way a DJ types them: Finnish and English, dances, warm-ups, lists to work on.
export const DANCES = [
  'perjantaitanssit', 'tanssi-ilta', 'sunnuntaitanssi', 'aamutanssi', 'kehotanssi', 'ecstatic', 'ecstatic dance',
  'morning dance', 'sunday dance', 'wave', 'flow', 'temple', 'full moon dance', 'tanssit',
];
export const WARM_UPS = ['warming up', 'warm up', 'warmup', 'lämmittely', 'opening', 'arrival'];
export const WORK_WORDS = ['worklist', 'backup list', 'working title', 'new list', 'ideas', 'vara', 'uudet', 'maybe'];
export const MOODS = [
  'grounding', 'heart opening', 'cacao', 'breathwork', 'soft landing', 'sweat', 'tribal', 'deep listening', 'sunrise',
  'juhannus', 'kesä', 'syksy', 'talvi', 'joulu chill', 'new moon', 'integration', 'devotional', 'body scan',
  'slow motion', 'shaking', 'closing circle', 'stretching', 'nature sounds', 'yoga', 'sauna', 'road trip', 'cleaning',
  'focus', 'running', 'piano', 'handpan', 'strings', 'voice', 'drums only', 'nordic', 'desert', 'balkan', 'kantele',
];
// Short forms of the five rhythms, as on a quick list: "chao 3", "stil 2".
export const RHYTHM_SHORT = ['flo', 'flw', 'stac', 'stc', 'chao', 'cha', 'lyr', 'lyri', 'stil', 'stll'];
export const MONTHS = [
  'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november',
  'december',
];
// Words for the character of a key, in a Camelot note: "7b - f major - bright patient morning".
export const KEY_MOODS = [
  'tender', 'restless', 'longing', 'bright', 'brooding', 'playful', 'solemn', 'hopeful', 'dark', 'sweet', 'proud',
  'melancholic', 'calm', 'yearning', 'patient', 'stormy', 'morning', 'evening', 'homecoming', 'farewell', 'courage',
];

// Names of playlists other curators made, which she follows or got shared (read-only).
export const CURATED = [
  'Barefoot wave', 'Sacred movement sundays', 'Night river journey', 'Organic house finds', 'Old forest journey',
  'Sunday morning sanctuary', 'Handpan and voice', 'Slow motion tribal', 'Cacao ceremony vol 2', 'Breathwork waves',
  'Ecstatic warm-ups', 'Melodic downtempo', 'Nordic folk dance', 'Desert grooves',
];
