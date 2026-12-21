import { sourceLink } from './source-link';

describe('sourceLink', () => {
  it('opens the repository at the commit that runs', () => {
    expect(sourceLink({ sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: '3f9c2e1a' })).toBe('https://github.com/chrisdejager/flowkey/tree/3f9c2e1a');
  });

  it('opens the repository itself for a local build', () => {
    expect(sourceLink({ sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: 'local' })).toBe('https://github.com/chrisdejager/flowkey');
  });

  it('opens a release at its tag', () => {
    expect(sourceLink({ sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: 'v0.2.0' })).toBe('https://github.com/chrisdejager/flowkey/tree/v0.2.0');
  });

  it('leaves out a trailing slash of the repository URL', () => {
    expect(sourceLink({ sourceUrl: 'https://example.org/someone/fork//', commit: 'abc' })).toBe('https://example.org/someone/fork/tree/abc');
    expect(sourceLink({ sourceUrl: 'https://example.org/someone/fork/', commit: 'local' })).toBe('https://example.org/someone/fork');
  });
});
