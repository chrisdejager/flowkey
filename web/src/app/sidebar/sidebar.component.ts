import { ChangeDetectionStrategy, Component, ElementRef, computed, inject, input, viewChild } from '@angular/core';
import { Router, RouterLink, RouterLinkActive } from '@angular/router';
import { SourceFooterComponent } from '../about/source-footer.component';
import { IgnoreHeldEnterDirective } from '../ignore-held-enter.directive';
import { IndexStore } from '../index/index.store';
import { Screen } from '../screen';
import { SessionStore } from '../session/session.store';
import { LibraryStatusComponent } from './library-status.component';
import { NewPlaylistComponent } from './new-playlist.component';
import { PlaylistNavComponent } from './playlist-nav.component';
import { SidebarState } from './sidebar-state';

/**
 * The sidebar, on every screen after login (App): a new playlist and Labels, the DJ's playlists, and their library. Who is signed in and the
 * links the licence and the key and BPM source ask for come at the end of the list of playlists. Only that list scrolls, so the rest stays in reach
 * (on a low window the sidebar scrolls as a whole). Its own button collapses it to its icons: New playlist and Labels. On a
 * narrow screen it slides in over the page, and closes when the DJ opens a playlist or Labels (`SidebarState`; App has the button that opens it).
 */
@Component({
  selector: 'app-sidebar',
  imports: [IgnoreHeldEnterDirective, RouterLink, RouterLinkActive, LibraryStatusComponent, NewPlaylistComponent, PlaylistNavComponent, SourceFooterComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <!-- tabindex: a tap on nothing in it does not take the focus out. -->
    <aside aria-label="Sidebar" tabindex="-1" [class.collapsed]="state.collapsed()" [class.over]="state.over()">
      <div class="brand">
        <button #toggle type="button" class="btn ghost icon" appIgnoreHeldEnter [attr.aria-label]="label()" [title]="label()" (click)="state.toggle()"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>@if (missesMessage()) {<span class="mark"></span>}</button>
        <span class="name">Flowkey</span>
      </div>
      <div class="top">
        <app-new-playlist [iconOnly]="state.collapsed()" (created)="playlists.playlistCreated()" (opened)="state.close()" />
        <nav aria-label="Flowkey">
          <a class="btn labels" routerLink="/labels" [queryParams]="labelsFrom() === null ? null : { from: labelsFrom() }"
            routerLinkActive="on" ariaCurrentWhenActive="page" [title]="state.collapsed() ? 'Labels' : ''" (click)="state.close()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 3.5V11l9.5 9.5 7.5-7.5L11 3.5H3.5z"/><path d="M7.8 7.8h.01" stroke-width="3" stroke-linecap="round"/></svg><span class="text">Labels</span></a>
        </nav>
      </div>
      <app-playlist-nav #playlists (opened)="state.close()">
        <!-- Seldom needed, so it scrolls with the playlists, at their end. -->
        @if (session.me(); as me) {
          <div class="session">
            <span class="account muted sub">Signed in as {{ me.name }}</span>
            <button type="button" class="btn ghost" (click)="logOut()">Log out</button>
          </div>
        }
        <app-source-footer />
      </app-playlist-nav>
      <app-library-status />
    </aside>
  `,
  styles: `
    :host { display: block; flex: none; min-height: 0; }
    /* On a low window the playlists keep a height to work in, and the sidebar scrolls as a whole. */
    aside { position: relative; width: 250px; height: 100%; overflow-y: auto; overscroll-behavior: contain; display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-3) var(--space-3) max(var(--space-3), var(--safe-bottom)); background: var(--surface-side); }
    .brand { display: flex; align-items: center; gap: var(--space-2); }
    .name { font-size: var(--text-lg); font-weight: 800; }
    .mark { position: absolute; top: 6px; right: 6px; width: 8px; height: 8px; border-radius: var(--radius-pill); background: var(--danger); }
    .brand .btn { position: relative; }
    aside:focus-visible { outline: none; }
    aside > * { flex: none; }
    aside > app-playlist-nav { flex: 1 0 0; min-height: 160px; }
    .top { display: flex; flex-wrap: wrap; gap: var(--space-2); }
    .top app-new-playlist { flex: 1; }
    .labels { padding: 0 10px; }
    .labels.on { background: var(--accent-bg); font-weight: 700; }
    aside > app-library-status { padding: var(--space-2) 0 0 10px; border-top: 1px solid var(--border); }
    .session { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
    .account { min-width: 0; overflow-wrap: anywhere; }
    .session .btn { flex: none; margin-right: calc(-1 * var(--space-3)); }
    /* Its icons, each with its name for a screen reader and as its title; the rest is one click away. */
    .collapsed { width: 64px; }
    .collapsed > app-playlist-nav, .collapsed > app-library-status, .collapsed .name { display: none; }
    .collapsed .top { flex-direction: column; }
    .collapsed .labels { width: var(--touch); padding: 0; justify-content: center; border-radius: var(--radius-pill); }
    .collapsed .text { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    /* On a narrow screen it slides in over the page. Closed it is out of reach by its visibility, as an open dialog in it must stay in sight when the screen gets narrow. */
    @media (max-width: 999.98px) {
      aside {
        position: fixed; inset: 0 auto 0 0; z-index: 5; width: calc(min(300px, 86vw) + var(--safe-left)); height: auto; padding-top: max(var(--space-2), var(--safe-top)); padding-left: calc(var(--space-3) + var(--safe-left));
        box-shadow: var(--shadow); transform: translateX(-100%); visibility: hidden; transition: transform 0.2s ease-out, visibility 0s 0.2s;
      }
      aside > app-playlist-nav { min-height: 240px; }
      .over { transform: none; visibility: visible; transition-delay: 0s; }
      /* It came under the DJ's finger: the second tap of a double-tap on the button that opened it does nothing in it. */
      .over > * { animation: settle 0.35s; }
    }
    @keyframes settle { from, to { pointer-events: none; } }
    @media (prefers-reduced-motion: reduce) { aside { transition: none; } }
  `,
})
export class SidebarComponent {
  protected readonly session = inject(SessionStore);
  protected readonly state = inject(SidebarState);
  private readonly screen = inject(Screen);
  private readonly index = inject(IndexStore);
  private readonly router = inject(Router);
  private readonly toggle = viewChild.required<ElementRef<HTMLButtonElement>>('toggle');
  /** The playlist the labels screen leads back to (App). */
  readonly labelsFrom = input.required<string | null>();
  /** A read or a refresh of the DJ's library failed, and the DJ cannot see it while only the icons show. */
  protected readonly missesMessage = computed(() => this.state.collapsed() && this.index.error() !== null);
  protected readonly label = computed(() => {
    if (this.screen.narrow()) {
      return 'Close the sidebar';
    }
    return this.state.collapsed() ? `Expand the sidebar${this.missesMessage() ? ': there is a message about your library' : ''}` : 'Collapse the sidebar';
  });

  /** It slid in: the focus goes in with it. */
  focus(): void {
    this.toggle().nativeElement.focus();
  }

  protected async logOut(): Promise<void> {
    this.state.close();
    await this.session.logout();
    await this.router.navigateByUrl('/login');
  }
}
