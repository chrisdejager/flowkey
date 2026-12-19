import { defineConfig, devices } from '@playwright/test';

/**
 * End-to-end tests (`make e2e`): a handful of critical flows in a real browser against the preview build
 * (compose.deploy.yml), the same images the server runs. They run in the `e2e` service of compose.e2e.yml (the
 * official Playwright image, same version as @playwright/test) on the preview project's network, so the app is
 * http://nginx (E2E_BASE_URL). `make e2e` resets the fake source to the fixtures first, so every run starts from the
 * same state.
 */
export default defineConfig({
  testDir: 'e2e',
  // The tests share one fake source; one at a time keeps a failure readable, in file order (first-login.spec.ts sees
  // the first login and its paced read, about half a minute; the others take seconds).
  workers: 1,
  forbidOnly: !!process.env['CI'],
  // No retry: a retry of the insert flow would find the fake source changed by the failed attempt.
  retries: 0,
  reporter: 'list',
  outputDir: 'test-results',
  use: {
    baseURL: process.env['E2E_BASE_URL'] ?? 'http://localhost:8090',
    // A trace is recorded for every test but kept only when it failed: `npx playwright show-trace <zip>`.
    trace: 'retain-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
