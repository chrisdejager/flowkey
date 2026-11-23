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
    <h1>Open a playlist</h1>
    @if (failure(); as failure) {
      <p role="alert">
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
              <span class="count">{{ playlist.trackCount }} {{ playlist.trackCount === 1 ? 'track' : 'tracks' }}</span>
              @if (!playlist.editable) {
                <span class="read-only">read-only</span>
              }
            </li>
          }
        </ul>
      } @else {
        <p>No playlists yet. Run <code>make fixtures</code> to load the sample.</p>
      }
    } @else {
      <p>Loading your playlists…</p>
    }
  `,
  styles: `
    :host { display: block; max-width: 32rem; }
    ul { list-style: none; padding: 0; }
    li { display: flex; gap: 1rem; align-items: baseline; padding: 0.5rem 0; border-bottom: 1px solid #ddd; }
    .name { flex: 1; }
    .count, .read-only { color: #666; font-size: 0.9em; }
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
