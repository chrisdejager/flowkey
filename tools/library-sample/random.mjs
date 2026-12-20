// A seeded random generator (mulberry32: 32-bit integer steps only), so the same seed gives the same library on every
// machine and Node version. Everything random in the sample goes through one of these.
const BASE62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

export function random(seed) {
  let state = seed >>> 0;
  const next = () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let t = state;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
  const int = (min, max) => min + Math.floor(next() * (max - min + 1));
  const pick = (list) => list[Math.floor(next() * list.length)];

  return {
    next,
    int,
    pick,
    chance: (p) => next() < p,
    // Picks by weight: weights[i] is how likely list[i] is, relative to the others.
    weighted: (list, weights) => {
      let rest = next() * weights.reduce((sum, w) => sum + w, 0);
      for (let i = 0; i < list.length; i++) {
        rest -= weights[i];
        if (rest < 0) return list[i];
      }
      return list.at(-1);
    },
    shuffled: (list) => {
      const copy = [...list];
      for (let i = copy.length - 1; i > 0; i--) {
        const j = Math.floor(next() * (i + 1));
        [copy[i], copy[j]] = [copy[j], copy[i]];
      }
      return copy;
    },
    // A Spotify-style id: 22 base-62 characters.
    id: () => Array.from({ length: 22 }, () => BASE62[Math.floor(next() * 62)]).join(''),
    // A number with three decimals, as Exportify writes the audio features.
    decimal: (min, max) => (min + next() * (max - min)).toFixed(3),
  };
}
