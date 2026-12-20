// Writes the made-up sample library (make library-sample): every file of fixtures/library-sample, from the seed in
// sample.mjs. Files the generator no longer writes are removed.
//
// Usage: node generate.mjs <directory>
import { writeFiles } from './disk.mjs';
import { sampleFiles } from './sample.mjs';

const [dir] = process.argv.slice(2);
if (dir === undefined) {
  console.error('Usage: node generate.mjs <directory>');
  process.exit(2);
}
const files = sampleFiles();
try {
  writeFiles(dir, files);
} catch (error) {
  console.error(error.message);
  process.exit(2);
}
console.log(`Wrote ${files.size} files to ${dir}.`);
