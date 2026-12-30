// What Angular's unit-test builder does before the specs (@angular/build, unit-test/runners/vitest/
// build-options.js), so the specs run the same under ng test and under Stryker: load the compiler
// (TestBed needs it for its testing module), put each test component in the document (focus() only
// works there), clean up after each test, and fail on unknown elements and properties.
import '@angular/compiler';
import { TestBed, TestComponentRenderer, getTestBed, ɵgetCleanupHook as getCleanupHook } from '@angular/core/testing';
import { BrowserTestingModule, platformBrowserTesting } from '@angular/platform-browser/testing';

class DocumentTestComponentRenderer extends TestComponentRenderer {
  override insertRootElement(rootElementId: string, tagName = 'div'): void {
    this.removeAllRootElements();
    const root = document.createElement(tagName);
    root.id = rootElementId;
    document.body.appendChild(root);
  }

  override removeAllRootElements(): void {
    document.querySelectorAll('[id^=root]').forEach((root) => {
      root.remove();
    });
  }
}

getTestBed().initTestEnvironment(BrowserTestingModule, platformBrowserTesting(), {
  errorOnUnknownElements: true,
  errorOnUnknownProperties: true,
});

// Mutation testing runs unit specs only (Chris, 2026-12-30). A spec that renders a component is not one: fail here, so
// it is excluded in vitest.config.mts instead of killing mutants. RouterTestingHarness comes through here too.
TestBed.createComponent = () => {
  throw new Error('This spec renders a component, so it is not a unit spec: exclude it in tools/stryker/vitest.config.mts.');
};

beforeEach(getCleanupHook(false));
// A spec's own configureTestingModule adds to this (the builder uses an NgModule; decorators are not
// compiled outside src/).
beforeEach(() => {
  TestBed.configureTestingModule({
    providers: [{ provide: TestComponentRenderer, useClass: DocumentTestComponentRenderer }],
  });
});
afterEach(getCleanupHook(true));
