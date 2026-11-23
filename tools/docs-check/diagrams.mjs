// Each ```mermaid block of a Markdown text, with the line of its opening fence, so a report points at the right place.
export function diagrams(markdown) {
  const lines = markdown.split('\n');
  const found = [];
  for (let i = 0; i < lines.length; i++) {
    if (!/^\s*```mermaid\s*$/.test(lines[i])) continue;
    const start = i + 1;
    const body = [];
    while (++i < lines.length && !/^\s*```\s*$/.test(lines[i])) body.push(lines[i]);
    found.push({ start, body: body.join('\n'), closed: i < lines.length });
  }
  return found;
}
