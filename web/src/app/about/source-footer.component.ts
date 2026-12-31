import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { sourceLink } from './source-link';

/**
 * The links at the end of every screen, in the sidebar and under the login screen (App): "Source code", the source of exactly the version that runs
 * (GET /api/about, no login needed), the AGPL's offer to everyone who uses it over a network; not there until it is
 * known, and a failed request leaves it out, as it adds nothing the DJ needs to work. Always there: the credit to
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
    :host { display: block; }
    footer { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); }
    a { text-decoration: none; }
    @media (pointer: coarse) { footer { column-gap: var(--space-4); } a { display: inline-flex; align-items: center; min-height: var(--touch); } }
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
