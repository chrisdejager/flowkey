import { ChangeDetectionStrategy, Component, inject, input } from '@angular/core';
import { Router, RouterLink, RouterLinkActive } from '@angular/router';
import { SourceFooterComponent } from '../about/source-footer.component';
import { SessionStore } from '../session/session.store';
import { LibraryStatusComponent } from './library-status.component';
import { NewPlaylistComponent } from './new-playlist.component';
import { PlaylistNavComponent } from './playlist-nav.component';

/**
 * The sidebar, on every screen after login (App): a new playlist, her playlists, Labels, her library, who is signed in, and the links
 * the licence and the key and BPM source ask for. Only the list of playlists scrolls, so the rest stays in reach
 * (on a low window the sidebar scrolls as a whole).
 */
@Component({
  selector: 'app-sidebar',
  imports: [RouterLink, RouterLinkActive, LibraryStatusComponent, NewPlaylistComponent, PlaylistNavComponent, SourceFooterComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <aside aria-label="Sidebar">
      <p class="brand">Flowkey</p>
      <app-new-playlist (created)="playlists.playlistCreated()" />
      <app-playlist-nav #playlists />
      <nav aria-label="Flowkey">
        <a class="labels" routerLink="/labels" [queryParams]="labelsFrom() === null ? null : { from: labelsFrom() }"
          routerLinkActive="on" ariaCurrentWhenActive="page"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 3.5V11l9.5 9.5 7.5-7.5L11 3.5H3.5z"/><path d="M7.8 7.8h.01" stroke-width="3" stroke-linecap="round"/></svg>Labels</a>
      </nav>
      <div class="library">
        <app-library-status />
        @if (session.me(); as me) {
          <div class="session">
            <span class="account muted sub">Signed in as {{ me.name }}</span>
            <button type="button" class="btn ghost" (click)="logOut()">Log out</button>
          </div>
        }
        <app-source-footer />
      </div>
    </aside>
  `,
  styles: `
    :host { display: block; min-height: 0; }
    /* On a low window the playlists keep a height to work in, and the sidebar scrolls as a whole. */
    aside { position: relative; height: 100%; overflow-y: auto; display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-4) var(--space-3) var(--space-3); background: var(--surface-side); }
    .brand { padding: 0 10px; font-size: var(--text-lg); font-weight: 800; line-height: 1.4; }
    aside > * { flex: none; }
    aside > app-playlist-nav { flex: 1 0 0; min-height: 160px; }
    .labels { display: flex; align-items: center; gap: 10px; min-height: var(--touch); padding: 0 10px; border-radius: var(--radius-control); color: var(--text); text-decoration: none; }
    .labels:hover { background: var(--surface-hover); }
    .labels.on { background: var(--accent-bg); font-weight: 700; }
    .library { display: flex; flex-direction: column; gap: var(--space-1); padding: var(--space-3) 10px 0; border-top: 1px solid var(--border); }
    .session { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
    .account { min-width: 0; overflow-wrap: anywhere; }
    .session .btn { flex: none; margin-right: calc(-1 * var(--space-3)); }
    /* A narrow screen stacks: the sidebar on top with a short list, and the page scrolls. */
    @media (max-width: 999.98px) {
      aside { height: auto; overflow-y: visible; }
      aside > app-playlist-nav { flex: none; min-height: 0; }
    }
  `,
})
export class SidebarComponent {
  protected readonly session = inject(SessionStore);
  private readonly router = inject(Router);
  /** The playlist the labels screen leads back to (App). */
  readonly labelsFrom = input.required<string | null>();

  protected async logOut(): Promise<void> {
    await this.session.logout();
    await this.router.navigateByUrl('/login');
  }
}
