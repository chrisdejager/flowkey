// @ts-check
/** Mutation testing of the frontend logic (no template), the counterpart of Infection in the backend (make
 * fe-mutation): every mutant killed. Screen components go through stryker.screens.config.mjs, reported only. */
/** @type {import('@stryker-mutator/api/core').PartialStrykerOptions} */
export default {
  testRunner: 'vitest',
  vitest: { configFile: 'tools/stryker/vitest.config.mts' },
  // Per test: Stryker runs only the tests that reach a mutant, not the whole suite.
  coverageAnalysis: 'perTest',
  // Static mutants (code run when a module loads: component style strings, constant tables) cannot be traced
  // to a test, so Stryker runs the whole suite for each; in taskmaster they took most of the time. Skipped
  // (Chris, 2026-12-14): the tests still check those values, only "every such value is read by a test" is not
  // proven.
  ignoreStatic: true,
  // make fe-mutation (tools/fe-mutation.sh) passes the changed logic files, whole, with --mutate,
  // overriding this set. main.ts is
  // bootstrap code no unit test runs, like Kernel.php in Infection.
  // *.testing.ts: answers shared by specs, test code like the specs themselves.
  mutate: ['src/**/*.ts', '!src/**/*.spec.ts', '!src/**/*.testing.ts', '!src/main.ts'],
  // A changed logic file can hold no mutants at all (an interface in api/types.ts): Vitest then finds no test related to
  // it and the dry run runs none. That is not a failure (phase 2 F8): a file with mutants and no tests still fails the
  // threshold below, as its mutants count as NoCoverage.
  allowEmpty: true,
  // Every mutant must be killed, covered or not (a NoCoverage mutant counts against the score).
  thresholds: { high: 100, low: 100, break: 100 },
  reporters: ['clear-text', 'html'],
  clearTextReporter: { reportTests: false }, // the score table and the surviving mutants are enough
  htmlReporter: { fileName: 'reports/mutation/index.html' },
  tempDirName: '.stryker-tmp',
  // A rerun after review fixes retests only the mutants whose code or covering tests changed. One file per
  // config, so the logic and screen runs don't overwrite each other's results. --force reruns everything.
  incremental: true,
  incrementalFile: 'reports/stryker-incremental-logic.json',
};
