// @ts-check
/** Mutation testing of the frontend logic (a .ts without a template), the counterpart of Infection in the backend (make
 * fe-mutation): only the unit specs run (vitest.config.mts), and every mutant they reach is killed (check.mjs). */
/** @type {import('@stryker-mutator/api/core').PartialStrykerOptions} */
export default {
  testRunner: 'vitest',
  // Always every unit spec, not only those that import the mutated files: with none of those Stryker would run no test
  // and pass, and a wrong pattern for the specs would look the same. Now "no tests" is always a failure.
  vitest: { configFile: 'tools/stryker/vitest.config.mts', related: false },
  // Per test: Stryker runs only the tests that reach a mutant, not the whole suite.
  coverageAnalysis: 'perTest',
  // Static mutants (code run when a module loads: constant tables) cannot be traced to a test, so Stryker runs the whole
  // suite for each; in an earlier project they took most of the time. Skipped (2026-12-14): the tests still check those
  // values, only "every such value is read by a test" is not proven.
  ignoreStatic: true,
  // Overridden by make fe-mutation (tools/fe-mutation.sh), which passes the logic files, whole, with --mutate and leaves
  // out the screen components. *.testing.ts: answers shared by specs, test code like the specs themselves.
  mutate: ['src/**/*.ts', '!src/**/*.spec.ts', '!src/**/*.testing.ts'],
  // No break here: Stryker's score also counts the mutants no unit spec reaches. check.mjs fails on a survivor.
  thresholds: { high: 100, low: 100, break: null },
  reporters: ['clear-text', 'html', 'json'],
  clearTextReporter: { reportTests: false, reportMutants: false }, // the score table; check.mjs lists the survivors
  htmlReporter: { fileName: 'reports/mutation/index.html' },
  jsonReporter: { fileName: 'reports/mutation/mutation.json' },
  tempDirName: '.stryker-tmp',
  // A rerun after review fixes retests only the mutants whose code or covering tests changed. --force reruns everything.
  incremental: true,
  incrementalFile: 'reports/stryker-incremental-logic.json',
};
