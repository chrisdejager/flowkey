import { ChangeDetectionStrategy, Component, OnInit, effect, inject, input, untracked } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { LabelPalette } from '../labels/label-palette';
import { SelectedTrackComponent } from './selected-track.component';
import { SetStore } from './set.store';
import { SourcePlaylistComponent } from './source-playlist.component';
import { PlaylistsModeComponent } from './playlists-mode.component';
import { SuggestionsComponent } from './suggestions.component';

/**
 * Route /set/:playlistId: the source playlist on the left, the selected track and the mode (Suggestions or Playlists) on
 * the right. The two columns scroll on their own, so the matches of a track far down a long playlist stay in view; on a
 * narrow screen they stack and the page scrolls. `?select=<source>:<reference>` (the player bar's "from <playlist>") selects that track once the playlist is
 * there; it goes from the URL at once. On the playlist already open the page stays and only selects it.
 */
@Component({
  selector: 'app-set-page',
  imports: [SourcePlaylistComponent, SelectedTrackComponent, SuggestionsComponent, PlaylistsModeComponent],
  providers: [SetStore],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.failure(); as failure) {
      <p class="alert" role="alert">
        Could not open this playlist.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
      <button type="button" class="btn again" (click)="open()">Try again</button>
    } @else if (store.playlist(); as playlist) {
      <h1>
        {{ playlist.name }}
        @if (playlist.holdsOtherEntries) {
          <span class="read-only muted">read-only: it holds a local file, an episode or a track Spotify removed</span>
        } @else if (!playlist.editable) {
          <span class="read-only muted">read-only</span>
        }
      </h1>
      @if (store.correctionError(); as failure) {
        <p class="alert correction" role="alert">
          Could not correct the BPM.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      }
      <div class="columns">
        <section class="left" aria-label="Source playlist"><app-source-playlist /></section>
        <section class="right" aria-label="Matches">
          <app-selected-track />
          <nav class="modes" aria-label="Mode">
            <button type="button" [class.on]="store.mode() === 'suggestions'" [attr.aria-current]="store.mode() === 'suggestions' ? 'page' : null"
              (click)="store.setMode('suggestions')">Suggestions</button>
            <button type="button" [class.on]="store.mode() === 'playlists'" [attr.aria-current]="store.mode() === 'playlists' ? 'page' : null"
              (click)="store.setMode('playlists')">Playlists</button>
          </nav>
          @if (store.mode() === 'suggestions') {
            <app-suggestions />
          } @else {
            <app-playlists-mode />
          }
        </section>
      </div>
    } @else {
      <p class="muted">Opening the playlist…</p>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; height: 100%; }
    h1 { font-size: 18px; font-weight: 600; margin: 0 0 var(--space-4); }
    .read-only { font-size: var(--text-md); font-weight: normal; }
    .again { align-self: flex-start; margin-top: var(--space-3); }
    .correction { margin: 0 0 var(--space-4); }
    /* On a very low window the columns keep a height to work in, and scroll out of view in main. */
    .columns { flex: 1; min-height: 320px; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); gap: var(--space-5); }
    .left, .right { min-height: 0; display: flex; flex-direction: column; }
    /* What is above the list of matches stays; on a low window the column scrolls, so the list keeps a height of its own. */
    .right { position: relative; gap: var(--space-4); overflow-y: auto; }
    .right > * { flex: none; }
    app-source-playlist { flex: 0 1 auto; min-height: 0; }
    .right > app-suggestions, .right > app-playlists-mode { flex: 1 0 0; min-height: 220px; }
    .modes { display: flex; gap: var(--space-1); border-bottom: 1px solid var(--border); }
    .modes button { padding: 10px var(--space-4); font: inherit; font-size: var(--text-base); color: var(--text-muted); background: none; border: 0; border-bottom: 2px solid transparent; cursor: pointer; }
    .modes .on { font-weight: 600; border-bottom: 2px solid var(--accent); }
    @media (max-width: 1200px) { .columns { gap: var(--space-4); } }
    @media (max-width: 999.98px) {
      :host { height: auto; }
      .columns { min-height: 0; grid-template-columns: minmax(0, 1fr); }
      .right { overflow-y: visible; }
      .right > app-suggestions, .right > app-playlists-mode { flex: none; min-height: 0; }
    }
  `,
})
export class SetPageComponent implements OnInit {
  protected readonly store = inject(SetStore);
  private readonly palette = inject(LabelPalette);

  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  /** From the route (withComponentInputBinding). */
  readonly playlistId = input.required<string>();
  /** `?select=`, from the route too. */
  readonly select = input<string>();

  /** The latest ?select=, which leaves the URL at once: a playlist that opens only at "Try again" still selects its track. */
  private asked: string | undefined;

  constructor() {
    // Only a later ?select= counts here (a link to this playlist while it is open): ngOnInit opens with the first one.
    let started = false;
    effect(() => {
      const select = this.select();
      untracked(() => {
        if (started && select !== undefined) {
          this.asked = select;
          void this.store.selectReference(select);
          this.dropSelect();
        }
      });
      started = true;
    });
  }

  ngOnInit(): void {
    this.asked = this.select();
    this.open();
    this.dropSelect();
    void this.palette.load();
  }

  protected open(): void {
    void this.store.open(this.playlistId(), this.asked);
  }

  /**
   * Once the store has ?select=, it goes from the URL at once (in place, not as a step in the history), so a reload or
   * the way back does not select it again, and leaving while the playlist loads stays left.
   */
  private dropSelect(): void {
    if (this.select() !== undefined) {
      void this.router.navigate([], { relativeTo: this.route, queryParams: { select: null }, queryParamsHandling: 'merge', replaceUrl: true });
    }
  }
}
