import assert from 'node:assert/strict';
import { test } from 'node:test';
import { diagrams } from './diagrams.mjs';

test('finds every mermaid block with the line of its fence', () => {
  const markdown = ['# Doc', '```mermaid', 'flowchart LR', '  a --> b', '```', 'text', '```ts', 'x', '```', '  ```mermaid', 'erDiagram', '  ```'].join('\n');

  assert.deepEqual(diagrams(markdown), [
    { start: 2, body: 'flowchart LR\n  a --> b', closed: true },
    { start: 10, body: 'erDiagram', closed: true },
  ]);
});

test('reports a fence that is never closed', () => {
  assert.deepEqual(diagrams('```mermaid\nflowchart LR'), [{ start: 1, body: 'flowchart LR', closed: false }]);
});
