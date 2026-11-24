import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { PlaylistSummary } from '../api/types';

/** Route /: her playlists, to open one as the source playlist (/set/:playlistId). */
@Component({
  selector: 'app-playlist-picker',
  imports: [RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <section class="card">
      <div class="card-head"><h1>Open a playlist</h1></div>
    @if (failure(); as failure) {
      <p class="alert pad" role="alert">
        Could not load your playlists.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (playlists(); as playlists) {
      @if (playlists.length > 0) {
        <ul>
          @for (playlist of playlists; track playlist.id) {
            <li>
              <a class="name" [routerLink]="['/set', playlist.id]">{{ playlist.name }}</a>
              <span class="count muted">{{ playlist.trackCount }} {{ playlist.trackCount === 1 ? 'track' : 'tracks' }}</span>
              @if (!playlist.editable) {
                <span class="read-only muted">read-only</span>
              }
            </li>
          }
        </ul>
      } @else {
        <p class="pad muted">No playlists yet. Run <code>make fixtures</code> to load the sample.</p>
      }
    } @else {
      <p class="pad muted">Loading your playlists…</p>
    }
    </section>
  `,
  styles: `
    :host { display: block; max-width: 40rem; margin: 0 auto; }
    .pad { padding: var(--space-4) 18px; }
    ul { list-style: none; margin: 0; padding: 0; }
    li { display: flex; gap: var(--space-3); align-items: center; padding: 0 18px; border-bottom: 1px solid var(--border-row); }
    li:last-child { border-bottom: 0; }
    .name { flex: 1; min-height: var(--touch-large); display: flex; align-items: center; color: var(--text); text-decoration: none; font-weight: 500; }
    .name:hover { color: var(--accent); }
    .count, .read-only { font-size: var(--text-md); }
  `,
})
export class PlaylistPickerComponent implements OnInit {
  private readonly api = inject(FlowkeyApi);

  /** Null while loading. */
  protected readonly playlists = signal<readonly PlaylistSummary[] | null>(null);
  protected readonly failure = signal<{ readonly requestId: string | null } | null>(null);

  ngOnInit(): void {
    void this.load();
  }

  private async load(): Promise<void> {
    try {
      this.playlists.set(await this.api.playlists());
    } catch (failure: unknown) {
      this.failure.set({ requestId: requestIdOf(failure) });
    }
  }
}
