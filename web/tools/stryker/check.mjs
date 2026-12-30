// @ts-check
/**
 * Fails when a mutant survived in one of the files just mutated (tools/fe-mutation.sh), as Infection's covered MSI of
 * 100 does. Stryker's own threshold cannot say this: it also counts the mutants no unit spec reaches, which are not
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

/** @type {{ files: Record<string, { source: string, mutants: { status: string, mutatorName: string, replacement?: string, location: { start: { line: number, column: number }, end: { line: number, column: number } } }[] }> }} */
const { files } = JSON.parse(readFileSync(report, 'utf8'));
const mutants = mutated.flatMap((file) => (files[file]?.mutants ?? []).map((mutant) => ({ file, ...mutant })));
const survivors = mutants.filter(({ status }) => status === 'Survived');
const notCovered = mutants.filter(({ status }) => status === 'NoCoverage').length;
const tested = mutants.filter(({ status }) => ['Killed', 'Timeout', 'Survived'].includes(status)).length;

for (const { file, mutatorName, location, replacement } of survivors) {
  const line = files[file]?.source.split('\n')[location.start.line - 1]?.trim();
  console.error(`Survived ${file}:${location.start.line}:${location.start.column} ${mutatorName}\n  ${line}\n  → ${replacement}`);
}
console.log(`Mutation testing: ${tested - survivors.length} of ${tested} mutants killed; ${notCovered} in code no unit spec covers, not tested.`);
process.exit(survivors.length > 0 ? 1 : 0);
