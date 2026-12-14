// @ts-check
/**
 * Mutation testing of the screen components (a .ts with a template): reported, never a break.
 * Their tests cover behaviour, not every locator and class binding, so a surviving mutant here is a
 * signal for the reviewer, listed in the pull request body, not work for the builder (code-quality;
 * Chris, 2026-12-14). make fe-mutation decides which files go here and passes only their changed lines
 * (path:start-end) with --mutate; make fe-mutation-all passes whole files.
 */
import logic from './stryker.config.mjs';

/** @type {import('@stryker-mutator/api/core').PartialStrykerOptions} */
export default {
  ...logic,
  thresholds: { high: 100, low: 80, break: null },
  // The score table per file is the report; the mutants themselves are in the HTML report.
  clearTextReporter: { reportTests: false, reportMutants: false },
  htmlReporter: { fileName: 'reports/mutation/screens.html' },
  incrementalFile: 'reports/stryker-incremental-screens.json',
};
