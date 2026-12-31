/** The media query of `Screen`, which jsdom does not have: every test starts on a wide screen (setup.testing.ts), `resizeTo` makes it narrow or wide. */
class FakeMediaQueryList extends EventTarget {
  constructor(
    readonly media: string,
    public matches: boolean,
  ) {
    super();
  }
}

let narrow = false;
let lists: FakeMediaQueryList[] = [];

export function resizeTo(width: 'narrow' | 'wide'): void {
  narrow = width === 'narrow';
  for (const list of lists) {
    list.matches = narrow;
    list.dispatchEvent(new Event('change'));
  }
}

/** A new window, wide. */
export function newWindow(): void {
  narrow = false;
  lists = [];
}

window.matchMedia = (query: string) => {
  if (query !== '(max-width: 999.98px)') {
    throw new Error(`Not the media query of Screen: ${query}`);
  }
  const list = new FakeMediaQueryList(query, narrow);
  lists.push(list);
  return list as unknown as MediaQueryList;
};
