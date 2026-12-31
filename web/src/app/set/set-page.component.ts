import { ChangeDetectionStrategy, Component, ElementRef, Injector, OnInit, afterNextRender, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { Candidate } from '../api/types';
import { LabelPalette } from '../labels/label-palette';
import { formatLength } from '../player/player-clock';
import { Screen } from '../screen';
import { PlaylistAlertsComponent } from './playlist-alerts.component';
import { SelectedTrackComponent } from './selected-track.component';
import { SetStore } from './set.store';
import { SourcePlaylistComponent } from './source-playlist.component';
import { LibrarySearchComponent } from './library-search.component';
import { PlaylistsModeComponent } from './playlists-mode.component';
import { SuggestionsComponent } from './suggestions.component';

/** How long the columns take no click after a pick brought other rows under the DJ's finger: longer than the pause in a double-click (500 ms by default). */
const SHIELD_MS = 600;

/**
 * Route /set/:playlistId: the source playlist on the left, the selected track and the mode (Suggestions, Playlists or Search) on
 * the right. An empty playlist has no track to match: the DJ picks its first one from their library there, or, when the
 * DJ may not change it, there is nothing. The two columns scroll on their own, so the matches of a track far down a
 * long playlist stay in view; on a narrow screen the DJ sees one of them at a time, with a switch above it. A track the
 * DJ picks as the candidate brings the DJ to the playlist there, with the insert slots in view. The other column keeps
 * its place, its scroll position and what the DJ typed (it is hidden, not gone). `?select=<source>:<reference>` (the
 * player bar's "from <playlist>") selects that track once the playlist is there; it goes from the URL at once. On the
 * playlist already open the page stays and only selects it.
 */
@Component({
  selector: 'app-set-page',
  imports: [PlaylistAlertsComponent, SourcePlaylistComponent, SelectedTrackComponent, SuggestionsComponent, PlaylistsModeComponent, LibrarySearchComponent],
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
          <h1 [title]="playlist.name">{{ playlist.name }}</h1>
          <p class="count muted sub">
            @if (!playlist.itemsKnown) {
              read-only
            } @else {
              <span>{{ length }} {{ length === 1 ? 'track' : 'tracks' }}</span>
              @if (playlist.items.length > 0) {
                · {{ duration() }}
              }
              @if (playlist.holdsOtherEntries) {
                · read-only: it holds a local file, an episode or a track Spotify removed
              } @else if (!playlist.editable) {
                · read-only
              }
            }
          </p>
        </div>
        <button type="button" class="btn ghost icon" aria-label="Refresh source playlist" title="Refresh source playlist" [disabled]="store.refreshing()" (click)="store.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></button>
        @if (screen.narrow() && hasMatches()) {
          <div class="switch" role="group" aria-label="Show">
            <button #toPlaylist type="button" [class.on]="shown() === 'playlist'" [attr.aria-pressed]="shown() === 'playlist'" (click)="view.set('playlist')">Playlist</button>
            <button #toMatches type="button" [class.on]="shown() === 'matches'" [attr.aria-pressed]="shown() === 'matches'" (click)="view.set('matches')">
              @if (picksFirst()) {
                First track
              } @else if (matchesFailed()) {
                Matches<span class="visually-hidden">, could not load</span> <span class="failed" aria-hidden="true">!</span>
              } @else {
                Matches
                @let count = store.matchCount();
                @if (count !== null) {
                  <span class="number">{{ count }}</span>
                }
              }
            </button>
          </div>
        }
      </div>
      @if (store.correctionError(); as failure) {
        <p class="alert correction" role="alert">
          Could not correct the BPM.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      }
      @if (screen.narrow() && shown() === 'matches') {
        <app-playlist-alerts class="card" />
      }
      <div class="columns" [class.matches]="shown() === 'matches'">
        <section class="left" aria-label="Source playlist">
          @if (screen.narrow() && store.needsPlace()) {
            <p class="place sub" role="status">Select the track that “{{ store.candidate()?.title }}” goes next to.</p>
          }
          <app-source-playlist />
        </section>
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
            <app-suggestions (picked)="picked()" />
          } @else if (store.mode() === 'playlists') {
            <app-playlists-mode (picked)="picked()" />
          } @else {
            <app-library-search (picked)="store.setCandidate($event); picked()" (played)="store.setCandidate($event)" />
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
    .switch { flex: 0 1 340px; margin-left: auto; display: flex; gap: var(--space-1); padding: var(--space-1); background: var(--surface-side); border-radius: var(--radius-row); }
    .switch button { flex: 1; min-height: var(--touch); padding: 0 var(--space-2); font: inherit; font-weight: 700; color: var(--text-muted); background: none; border: 0; border-radius: var(--radius-control); cursor: pointer; }
    .switch .on { color: var(--text); background: var(--accent-bg); }
    .switch .number { margin-left: 2px; font-size: var(--text-sm); font-weight: 600; }
    .switch .failed { display: inline-block; width: 18px; margin-left: 6px; border-radius: var(--radius-pill); background: var(--danger); color: var(--surface-side); font-size: var(--text-sm); font-weight: 800; line-height: 18px; }
    .place { padding: 0 var(--space-1) var(--space-2); }
    app-playlist-alerts { flex: none; }
    app-playlist-alerts:has(p) { margin-bottom: var(--space-2); }
    @media (max-width: 999.98px) {
      .top { min-height: var(--touch); padding-left: var(--menu-room); margin-bottom: var(--space-2); gap: var(--space-2); }
      .top > div:first-child { flex: 1; min-width: 0; }
      h1 { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
      :host > .alert:first-child, :host > .muted:first-child { padding: 10px 0 0 var(--menu-room); }
      .columns { min-height: 160px; grid-template: minmax(0, 1fr) / minmax(0, 1fr); }
      /* One column at a time, both in the same place. By its visibility, so the other one keeps its scroll position. */
      .left, .right { grid-area: 1 / 1; }
      .columns:not(.matches) > .right, .matches > .left { visibility: hidden; }
      .right { overscroll-behavior: contain; }
    }
    /* On a phone the switch has a line of its own, and the matches scroll with what is above them. */
    @media (max-width: 559.98px) {
      .top { flex-wrap: wrap; }
      .switch { flex: 1 0 100%; margin-left: calc(-1 * var(--menu-room)); }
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

  protected readonly screen = inject(Screen);
  private readonly toPlaylist = viewChild<ElementRef<HTMLButtonElement>>('toPlaylist');
  private readonly toMatches = viewChild<ElementRef<HTMLButtonElement>>('toMatches');

  protected readonly picksFirst = computed(() => this.store.empty() && this.store.playlist()?.editable === true);
  /** There is a right column: a track to match, or a first one to pick. */
  protected readonly hasMatches = computed(() => this.picksFirst() || (this.store.playlist()?.itemsKnown === true && !this.store.empty()));
  /** The active mode could not load anything for the selected track: the matches say more. */
  protected readonly matchesFailed = computed(() => ({ suggestions: this.store.suggestionsError(), playlists: this.store.playlistsError(), search: null })[this.store.mode()] !== null);
  /** The row of the selected track, wherever it goes. */
  private readonly selectedRow = computed(() => this.store.rowKeys()[this.store.selected() ?? -1] ?? null);
  /** The column a narrow screen shows. A wide one shows both, and this waits for a narrow one. */
  protected readonly view = signal<'playlist' | 'matches'>('playlist');
  /** How long the playlist plays, over its tracks: an other entry has no known length. */
  protected readonly duration = computed(() => formatLength((this.store.playlist()?.items ?? []).reduce((total, item) => total + item.durationMs, 0)));
  protected readonly shown = computed(() => (this.hasMatches() ? this.view() : 'playlist'));
  private readonly justPicked = signal(false);
  private shieldTimer: ReturnType<typeof setTimeout> | undefined;
  /**
   * On a narrow screen a pick puts the playlist under the DJ's finger, where the second tap of a double-tap would remove or insert something. And the first track is on its way, or only just in: then its matches stand where the found tracks stood, and the second
   * click of a double-click would land on one of them, on its play button or on a tab. So a shield is over the columns. It
   * leaves the focus where it is. The keyboard needs no shield: the focus is on the new row by then.
   */
  protected readonly shielded = computed(() => this.justPicked() || (this.picksFirst() && this.store.changing()));

  /** The DJ picked a first track, and it is not in yet. */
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
          this.view.set('playlist'); // where the track is
          this.dropSelect();
        }
      });
      started = true;
    });
    // The found track the DJ picked had the focus and is gone now: it goes on to the same track in the playlist, unless the DJ moved it.
    effect(() => {
      if (!this.picksFirst() && this.picking) {
        this.picking = false;
        untracked(() => this.shield()); // from now, however long the answer took
        afterNextRender(() => {
          if (document.activeElement === document.body) {
            this.focusShown();
          }
        }, { injector: this.injector });
      }
    });
    // On a narrow screen the insert slots are in view when the DJ comes to the playlist, and when the DJ selects another track there. Not when the
    // selected track only got another place (a move across it, a removal above it): the DJ is looking at something else then.
    let wasHere = false;
    effect(() => {
      const isHere = this.screen.narrow() && this.shown() === 'playlist';
      const cameBack = isHere && !wasHere;
      if (isHere && this.store.candidate() !== null && this.selectedRow() !== null) {
        afterNextRender(() => this.source()?.showSlots(cameBack), { injector: this.injector });
      }
      wasHere = isHere;
    });
  }

  ngOnInit(): void {
    this.asked = this.select();
    this.open();
    this.dropSelect();
    void this.palette.load();
  }

  /** The DJ picked a candidate. On a narrow screen the DJ goes on in the playlist, where the insert slots are; one the DJ may not change has none. */
  protected picked(): void {
    if (this.screen.narrow() && this.store.playlist()?.editable === true) {
      this.shield();
      this.view.set('playlist');
      afterNextRender(() => this.focusShown(), { injector: this.injector });
    }
  }

  /** The focus was on something that is gone or hidden now: it goes on to the selected track in the playlist, or to the switch of a narrow screen. */
  private focusShown(): void {
    if (this.screen.narrow() && this.shown() === 'matches') {
      this.toMatches()?.nativeElement.focus();
    } else if (this.source()?.focusSelected() !== true) {
      this.toPlaylist()?.nativeElement.focus();
    }
  }

  private shield(): void {
    clearTimeout(this.shieldTimer);
    this.justPicked.set(true);
    this.shieldTimer = setTimeout(() => this.justPicked.set(false), SHIELD_MS);
  }

  protected pickFirst(track: Candidate): void {
    this.shield();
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
