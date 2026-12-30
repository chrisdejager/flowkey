// @ts-check
/**
 * Fails when a line of web/src is run by no Vitest test (Chris, 2026-12-30), the counterpart of
 * api/tools/coverage-check.php: mutation testing covers only what the unit specs cover, so this is what proves the rest
 * is tested at all. Templates count too. Lines only: many branches are defaults for what should not happen.
 *
 * Usage, after ng test with coverage: node tools/coverage-check.mjs coverage/flowkey/lcov.info (make fe-coverage-check)
 */
import { existsSync, globSync, readFileSync } from 'node:fs';

/** The one place for code no test has to run; every entry needs its reason. An ignore comment in the code is refused. */
const excluded = new Map([
  ['src/main.ts', 'only starts the app in a browser, which every end-to-end flow does (make e2e)'],
]);

const report = process.argv[2];
if (report === undefined || !existsSync(report)) {
  console.error(`Cannot read the coverage report ${report ?? '(usage: node tools/coverage-check.mjs <lcov.info>)'}.`);
  process.exit(2);
}

/** @type {Map<string, Map<number, number>>} per file, how often each line ran */
const covered = new Map();
for (const record of readFileSync(report, 'utf8').split('end_of_record')) {
  const file = /^SF:(.+)$/m.exec(record)?.[1];
  if (file !== undefined) {
    covered.set(file, new Map([...record.matchAll(/^DA:(\d+),(\d+)/gm)].map(([, line, count]) => [Number(line), Number(count)])));
  }
}

let lines = 0;
/** @type {string[]} */
const problems = [];
// Specs and their *.testing.ts helpers are test code.
for (const file of globSync('src/**/*.ts').filter((path) => !/\.(spec|testing|d)\.ts$/.test(path)).sort()) {
  readFileSync(file, 'utf8').split('\n').forEach((text, index) => {
    if (/(?:istanbul|[cv]8|node:coverage)\s+ignore\s/.test(text)) {
      problems.push(`${file}:${index + 1} opts out with an ignore comment: exclude it in tools/coverage-check.mjs, with a reason`);
    }
  });
  if (excluded.has(file)) {
    continue;
  }
  const counts = covered.get(file);
  if (counts === undefined) {
    problems.push(`${file} is not in the coverage report`);
    continue;
  }
  lines += counts.size;
  problems.push(...[...counts].filter(([, count]) => count === 0).map(([line]) => `${file}:${line}`));
}

if (problems.length > 0) {
  console.error(`Coverage: run by no test — test it or remove it:\n${problems.map((problem) => `  ${problem}`).join('\n')}`);
  process.exit(1);
}
if (lines === 0) {
  console.error(`The coverage report ${report} holds no lines.`);
  process.exit(2);
}
console.log(`Coverage: all ${lines} lines run by a test (left out: ${[...excluded.keys()].join(', ')}).`);
