// @ts-check
/**
 * Fails when a mutant in one of the files just mutated (tools/fe-mutation.sh) was reached by a unit spec and not killed,
 * as Infection's covered MSI of 100 does. That includes a mutant whose run crashed (no test failed on it) and one that
 * a Stryker disable comment in the code switched off; only static mutants may be skipped (ignoreStatic, stryker.config.mjs). Stryker's own threshold cannot say this: it also counts the mutants no unit spec reaches, which are not
 * asked for (Chris, 2026-12-30; make fe-coverage-check proves that code is tested), and those of other files that an
 * incremental run carries along.
 *
 * Usage, in web/: node tools/stryker/check.mjs <file>...
 */
import { existsSync, readFileSync } from 'node:fs';

const report = 'reports/mutation/mutation.json';
const mutated = process.argv.slice(2);
if (!existsSync(report)) {
  console.error(`Cannot read Stryker's report ${report}.`);
  process.exit(2);
}

/** @type {{ files: Record<string, { source: string, mutants: { status: string, mutatorName: string, statusReason?: string, replacement?: string, location: { start: { line: number, column: number }, end: { line: number, column: number } } }[] }> }} */
const { files } = JSON.parse(readFileSync(report, 'utf8'));
const mutants = mutated.flatMap((file) => (files[file]?.mutants ?? []).map((mutant) => ({ file, ...mutant })));
/** @param {(typeof mutants)[number]} mutant */
const isSkippedStatic = ({ status, statusReason }) => status === 'Ignored' && statusReason?.startsWith('Static mutant') === true;
const killed = mutants.filter(({ status }) => status === 'Killed' || status === 'Timeout').length;
const notCovered = mutants.filter(({ status }) => status === 'NoCoverage').length;
const notKilled = mutants.filter((mutant) => !['Killed', 'Timeout', 'NoCoverage'].includes(mutant.status) && !isSkippedStatic(mutant));

for (const { file, status, statusReason, mutatorName, location, replacement } of notKilled) {
  const line = files[file]?.source.split('\n')[location.start.line - 1]?.trim();
  const reason = statusReason === undefined ? '' : ` (${statusReason.split('\n')[0]})`;
  console.error(`${status} ${file}:${location.start.line}:${location.start.column} ${mutatorName}${reason}\n  ${line}\n  → ${replacement}`);
}
console.log(`Mutation testing: ${killed} of ${killed + notKilled.length} mutants killed; ${notCovered} in code no unit spec covers, not tested.`);
const withoutMutants = mutated.filter((file) => files[file] === undefined);
if (withoutMutants.length > 0) {
  console.log(`No mutants in: ${withoutMutants.join(', ')}`);
}
process.exit(notKilled.length > 0 ? 1 : 0);
