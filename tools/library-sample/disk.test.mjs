import assert from 'node:assert/strict';
import { mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, beforeEach, test } from 'node:test';
import { differences, writeFiles } from './disk.mjs';

let dir;
beforeEach(() => {
  dir = mkdtempSync(join(tmpdir(), 'library-sample-'));
});
afterEach(() => rmSync(dir, { recursive: true, force: true }));

const files = new Map([
  ['a.csv', '"x"\n'],
  ['README.md', '# Sample\n'],
]);

test('writes every file and removes the ones it no longer writes', () => {
  writeFileSync(join(dir, 'stale.csv'), 'old');

  writeFiles(dir, files);

  assert.deepEqual(readdirSync(dir).sort(), ['README.md', 'a.csv']);
  assert.equal(readFileSync(join(dir, 'a.csv'), 'utf8'), '"x"\n');
});

test('finds no difference in what it wrote', () => {
  writeFiles(dir, files);

  assert.deepEqual(differences(dir, files), []);
});

test('names a changed, a missing and an extra file', () => {
  writeFiles(dir, files);
  writeFileSync(join(dir, 'a.csv'), '"y"\n');
  rmSync(join(dir, 'README.md'));
  writeFileSync(join(dir, 'hand-made.csv'), '');

  assert.deepEqual(differences(dir, files), ['missing: README.md', 'changed: a.csv', 'not generated: hand-made.csv']);
});

test('a directory that is not there misses every file', () => {
  assert.deepEqual(differences(join(dir, 'nope'), files), ['missing: README.md', 'missing: a.csv']);
});
