import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { sourceLink } from './source-link';

/**
 * The footer of every screen, the login screen too (App): "Source code", the source of exactly the version that runs
 * (GET /api/about, no login needed), the AGPL's offer to everyone who uses it over a network; not there until it is
 * known, and a failed request leaves it out, as it adds nothing she needs to work. Always there: the credit to
 * GetSongBPM, a key and BPM source whose free API requires a link back on the site.
 */
@Component({
  selector: 'app-source-footer',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <footer>
      @if (link(); as href) {
        <a class="source muted sub" [href]="href" target="_blank" rel="noopener">Source code</a>
      }
      <a class="credit muted sub" href="https://getsongbpm.com" target="_blank" rel="noopener">Key and BPM data: GetSongBPM</a>
    </footer>
  `,
  styles: `
    footer { padding: var(--space-3) var(--gutter); display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-2) var(--space-5); }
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
