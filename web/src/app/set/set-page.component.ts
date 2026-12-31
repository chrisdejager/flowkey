import { ChangeDetectionStrategy, Component, Injector, OnInit, afterNextRender, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { Candidate } from '../api/types';
import { LabelPalette } from '../labels/label-palette';
import { SelectedTrackComponent } from './selected-track.component';
import { SetStore } from './set.store';
import { SourcePlaylistComponent } from './source-playlist.component';
import { LibrarySearchComponent } from './library-search.component';
import { PlaylistsModeComponent } from './playlists-mode.component';
import { SuggestionsComponent } from './suggestions.component';

/** How long the columns take no click after she picked a first track: longer than the pause in a double-click (500 ms by default). */
const SHIELD_MS = 600;

/**
 * Route /set/:playlistId: the source playlist on the left, the selected track and the mode (Suggestions, Playlists or Search) on
 * the right. An empty playlist has no track to match: she picks its first one from her library there, or, when she may
 * not change it, there is nothing. The two columns scroll on their own, so the matches of a track far down a long playlist stay in view; on a
 * narrow screen they stack and the page scrolls. `?select=<source>:<reference>` (the player bar's "from <playlist>") selects that track once the playlist is
 * there; it goes from the URL at once. On the playlist already open the page stays and only selects it.
 */
@Component({
  selector: 'app-set-page',
  imports: [SourcePlaylistComponent, SelectedTrackComponent, SuggestionsComponent, PlaylistsModeComponent, LibrarySearchComponent],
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
      @let length = playlist.items.length + playlist.otherEntries.length;
      <div class="top">
        <div>
          <h1>{{ playlist.name }}</h1>
          <p class="count muted sub">
            @if (!playlist.itemsKnown) {
              read-only
            } @else {
              {{ length }} {{ length === 1 ? 'track' : 'tracks' }}
              @if (playlist.holdsOtherEntries) {
                · read-only: it holds a local file, an episode or a track Spotify removed
              } @else if (!playlist.editable) {
                · read-only
              }
            }
          </p>
        </div>
        <button type="button" class="btn ghost icon" aria-label="Refresh source playlist" title="Refresh source playlist" [disabled]="store.refreshing()" (click)="store.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></button>
      </div>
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
        @if (picksFirst()) {
        <section class="right first" aria-label="First track" [class.busy]="store.changing()">
          <h2>Pick a first track</h2>
          <!-- Playing a track only plays it: a click on the track itself inserts it. -->
          <app-library-search (picked)="pickFirst($event)" />
        </section>
        } @else if (length > 0) {
        <section class="right" aria-label="Matches">
          <app-selected-track />
          <nav class="modes" aria-label="Mode">
            <button type="button" [class.on]="store.mode() === 'suggestions'" [attr.aria-current]="store.mode() === 'suggestions' ? 'page' : null"
              (click)="store.setMode('suggestions')">Suggestions</button>
            <button type="button" [class.on]="store.mode() === 'playlists'" [attr.aria-current]="store.mode() === 'playlists' ? 'page' : null"
              (click)="store.setMode('playlists')">Playlists</button>
            <button type="button" [class.on]="store.mode() === 'search'" [attr.aria-current]="store.mode() === 'search' ? 'page' : null"
              (click)="store.setMode('search')">Search</button>
          </nav>
          @if (store.mode() === 'suggestions') {
            <app-suggestions />
          } @else if (store.mode() === 'playlists') {
            <app-playlists-mode />
          } @else {
            <app-library-search (picked)="store.setCandidate($event)" (played)="store.setCandidate($event)" />
          }
        </section>
        }
        @if (shielded()) {
          <div class="shield" (mousedown)="$event.preventDefault()"></div>
        }
      </div>
    } @else {
      <p class="muted">Opening the playlist…</p>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; height: 100%; }
    .top { display: flex; align-items: center; gap: var(--space-3); margin-bottom: 14px; }
    h1 { overflow-wrap: anywhere; }
    .count { margin-top: 2px; }
    .again { align-self: flex-start; margin-top: var(--space-3); }
    .correction { margin: 0 0 var(--space-3); }
    /* The columns run on to the player bar. On a very low window they keep a height to work in, and scroll out of view in main. */
    .columns { flex: 1; min-height: 320px; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); gap: 18px; position: relative; }
    .shield { position: absolute; inset: 0; z-index: 2; user-select: none; }
    .left, .right { min-height: 0; display: flex; flex-direction: column; }
    app-source-playlist { flex: 1 1 auto; min-height: 0; }
    /* What is above the list of matches stays. The list has a height it keeps (in the mode's component); when that does not fit, the column scrolls. */
    .right { position: relative; overflow-y: auto; background: var(--surface); border-radius: var(--radius-card) var(--radius-card) 0 0; }
    .right > * { flex: none; }
    .right > app-suggestions, .right > app-playlists-mode, .right > app-library-search { flex: 1 0 auto; }
    .first h2 { padding: 14px var(--space-4) 0; }
    .first.busy { opacity: 0.6; }
    .modes { display: flex; gap: var(--space-1); padding: var(--space-2) var(--space-3) 0; }
    .modes button { min-height: var(--touch); padding: 0 var(--space-3); font: inherit; font-weight: 600; color: var(--text-muted); background: none; border: 0; border-radius: var(--radius-control); cursor: pointer; }
    .modes button:hover { color: var(--text); }
    .modes .on { color: var(--text); background: var(--surface-raised); }
    @media (max-width: 999.98px) {
      :host { height: auto; }
      .columns { min-height: 0; grid-template-columns: minmax(0, 1fr); }
      .right { overflow-y: visible; }
      .right > app-suggestions, .right > app-playlists-mode, .right > app-library-search { flex: none; }
    }
  `,
})
export class SetPageComponent implements OnInit {
  protected readonly store = inject(SetStore);
  private readonly palette = inject(LabelPalette);

  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly injector = inject(Injector);
  private readonly source = viewChild(SourcePlaylistComponent);

  /** From the route (withComponentInputBinding). */
  readonly playlistId = input.required<string>();
  /** `?select=`, from the route too. */
  readonly select = input<string>();

  protected readonly picksFirst = computed(() => this.store.empty() && this.store.playlist()?.editable === true);
  private readonly justPicked = signal(false);
  /**
   * The first track is on its way, or only just in: then its matches stand where the found tracks stood, and the second
   * click of a double-click would land on one of them, on its play button or on a tab. So a shield is over the columns. It
   * leaves the focus where it is. The keyboard needs no shield: the focus is on the new row by then.
   */
  protected readonly shielded = computed(() => this.justPicked() || (this.picksFirst() && this.store.changing()));

  /** She picked a first track, and it is not in yet. */
  private picking = false;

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
    // The found track she picked had the focus and is gone now: it goes on to the same track in the playlist, unless she moved it.
    effect(() => {
      if (!this.picksFirst() && this.picking) {
        this.picking = false;
        afterNextRender(() => {
          if (document.activeElement === document.body) {
            this.source()?.focusFirst();
          }
        }, { injector: this.injector });
      }
    });
  }

  ngOnInit(): void {
    this.asked = this.select();
    this.open();
    this.dropSelect();
    void this.palette.load();
  }

  protected pickFirst(track: Candidate): void {
    this.justPicked.set(true);
    setTimeout(() => this.justPicked.set(false), SHIELD_MS);
    this.picking = true;
    void this.store.insertFirst(track);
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
