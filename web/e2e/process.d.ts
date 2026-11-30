/**
 * The one Node API the Playwright config uses. Declared here instead of adding @types/node (not a dependency);
 * Playwright runs the config in Node, where `process.env` exists.
 */
declare const process: { readonly env: Readonly<Record<string, string | undefined>> };
