import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { sourceLink } from './source-link';

/**
 * The footer of every screen, the login screen too (App): "Source code", the source of exactly the version that runs
 * (GET /api/about, no login needed), the AGPL's offer to everyone who uses it over a network. Nothing until it is
 * known; a failed request leaves it out, as it adds nothing she needs to work.
 */
@Component({
  selector: 'app-source-footer',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (link(); as href) {
      <footer>
        <a class="muted sub" [href]="href" target="_blank" rel="noopener">Source code</a>
      </footer>
    }
  `,
  styles: `
    footer { padding: var(--space-3) var(--gutter); text-align: center; }
    a { text-decoration: none; }
    a:hover, a:focus-visible { color: var(--text); text-decoration: underline; }
  `,
})
export class SourceFooterComponent {
  private readonly api = inject(FlowkeyApi);
  protected readonly link = signal<string | null>(null);

  constructor() {
    this.api.about().then(
      (about) => this.link.set(sourceLink(about)),
      () => undefined,
    );
  }
}
