// Fails when the sample library on disk differs from what the generator writes (make library-sample-check, part of
// make quality): a hand edit, or a changed generator without make library-sample. Generates in memory and compares.
//
// Usage: node check.mjs <directory>
import { differences } from './disk.mjs';
import { sampleFiles } from './sample.mjs';

const [dir] = process.argv.slice(2);
if (dir === undefined) {
  console.error('Usage: node check.mjs <directory>');
  process.exit(2);
}
const found = differences(dir, sampleFiles());
if (found.length > 0) {
  console.error(`${dir} is not what tools/library-sample writes (run make library-sample):`);
  for (const line of found) console.error(`  ${line}`);
  process.exit(1);
}
console.log(`${dir} is what tools/library-sample writes.`);
