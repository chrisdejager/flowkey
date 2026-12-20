// The generated files on disk: the directory holds what the generator writes and nothing else.
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { basename, join, resolve } from 'node:path';

const filesIn = (dir) => (existsSync(dir) ? readdirSync(dir, { withFileTypes: true }).filter((e) => e.isFile()).map((e) => e.name) : []);
const byName = (a, b) => (a < b ? -1 : a > b ? 1 : 0);

const DIRECTORY = 'library-sample';

// Writes every file and removes the files the generator no longer writes (a renamed playlist leaves no old CSV). As it
// removes what it does not write, it only writes to a directory named library-sample: `node generate.mjs .` in the
// repository would otherwise remove the Makefile and everything next to it.
export function writeFiles(dir, files) {
  if (basename(resolve(dir)) !== DIRECTORY) {
    throw new Error(`The sample library only writes to a directory named ${DIRECTORY}, not to ${dir}: it removes every other file there.`);
  }
  mkdirSync(dir, { recursive: true });
  for (const name of filesIn(dir)) {
    if (!files.has(name)) rmSync(join(dir, name));
  }
  for (const [name, content] of files) writeFileSync(join(dir, name), content);
}

// What differs between the directory and the files, one line per file, sorted by name; empty when they are the same.
export function differences(dir, files) {
  const onDisk = new Set(filesIn(dir));
  const lines = [];
  for (const [name, content] of files) {
    if (!onDisk.has(name)) lines.push([name, `missing: ${name}`]);
    else if (readFileSync(join(dir, name), 'utf8') !== content) lines.push([name, `changed: ${name}`]);
  }
  for (const name of onDisk) {
    if (!files.has(name)) lines.push([name, `not generated: ${name}`]);
  }
  return lines.sort(([a], [b]) => byName(a, b)).map(([, line]) => line);
}
