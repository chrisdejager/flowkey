// Fails when a Mermaid block in the Markdown docs does not parse (AGENTS.md: docs follow the code).
//
// Uses Mermaid's own parser, mermaid.parse(): the same grammar that renders the diagram, without drawing it. Mermaid
// sanitizes HTML labels (<br/>) with DOMPurify and touches a few DOM classes while it loads, so a jsdom window and
// those globals are set up before Mermaid is imported. Parsing does not lay out the diagram, so a layout-only problem
// would still pass; those are rare in hand-written docs.
//
// Usage: node check.mjs <file-or-directory>...
import { JSDOM } from 'jsdom';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { diagrams } from './diagrams.mjs';

const { window } = new JSDOM('');
for (const name of ['window', 'document', 'Element', 'HTMLElement', 'Node', 'DocumentFragment', 'DOMParser', 'SVGElement']) {
  globalThis[name] = name === 'window' ? window : window[name];
}
const { default: mermaid } = await import('mermaid');

const markdownFiles = (path) =>
  statSync(path).isDirectory()
    ? readdirSync(path).sort().flatMap((name) => markdownFiles(join(path, name)))
    : path.endsWith('.md') ? [path] : [];

const paths = process.argv.slice(2);
if (paths.length === 0) {
  console.error('Usage: node check.mjs <file-or-directory>...');
  process.exit(2);
}

const files = paths.flatMap(markdownFiles);
const errors = [];
let count = 0;
for (const file of files) {
  for (const { start, body, closed } of diagrams(readFileSync(file, 'utf8'))) {
    count++;
    if (!closed) {
      errors.push(`${file}:${start}: fence opened here is never closed`);
      continue;
    }
    try {
      await mermaid.parse(body);
    } catch (error) {
      errors.push(`${file}:${start}: ${String(error.message).split('\n').slice(0, 3).join('\n    ')}`);
    }
  }
}

if (errors.length === 0) {
  console.log(`Mermaid: ${count} diagram(s) in ${files.length} file(s) parse.`);
  process.exit(0);
}
console.error(`Mermaid: ${errors.length} problem(s):\n  ${errors.join('\n  ')}`);
process.exit(1);
