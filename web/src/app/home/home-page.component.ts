import { ChangeDetectionStrategy, Component, computed, effect, inject } from '@angular/core';
import { Router } from '@angular/router';
import { RecentPlaylists } from '../playlists/recent-playlists';

/**
 * Route /: goes on to the playlist she opened last in this browser. Without one (her first login, or none of them is
 * there any more) it says what to do: her playlists are in the sidebar.
 */
@Component({
  selector: 'app-home-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (recent.known() && last() === undefined) {
      <h1>Open a playlist</h1>
      <p class="note">Pick one of your playlists in the sidebar, or search for it. Next time Flowkey opens the last one by itself.</p>
    } @else {
      <p class="muted">Opening your last playlist…</p>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; gap: var(--space-2); }
    h1 { font-size: 18px; font-weight: 600; }
  `,
})
export class HomePageComponent {
  protected readonly recent = inject(RecentPlaylists);
  private readonly router = inject(Router);
  protected readonly last = computed(() => this.recent.playlists().at(0));

  constructor() {
    effect(() => {
      const last = this.last();
      if (last !== undefined) {
        // In place of this page, so the way back does not come here and go on again.
        void this.router.navigate(['/set', last.id], { replaceUrl: true });
      }
    });
  }
}
