import angular from '@analogjs/vite-plugin-angular';
import { defineConfig } from 'vitest/config';

// Plain Vitest for Stryker only: Stryker drives Vitest itself and cannot go through ng test.
// The Analog plugin compiles the components ahead of time, as ng build and ng test do; without it
// Angular compiles them just in time, and then signal queries and inputs (viewChild(), input())
// are never set.
export default defineConfig({
  plugins: [angular({ tsconfig: 'tsconfig.spec.json' })],
  test: {
    globals: true,
    environment: 'jsdom',
    include: ['src/**/*.spec.ts'],
    // Unit specs only: a spec that renders a component is not one, and test-setup.ts refuses it (createComponent).
    exclude: ['src/**/*.component.spec.ts', 'src/app/app.spec.ts', 'src/app/set/set-page.*.spec.ts'],
    setupFiles: ['tools/stryker/test-setup.ts', 'src/setup.testing.ts'],
  },
});
