import { beforeEach } from 'vitest';
import { newWindow } from './app/screen.testing';

// Runs before every spec file (angular.json, tools/stryker/vitest.config.mts).
beforeEach(newWindow);
