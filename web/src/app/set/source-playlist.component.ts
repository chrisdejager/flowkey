import { CdkDrag, CdkDragDrop, CdkDragHandle, CdkDragMove, CdkDropList } from '@angular/cdk/drag-drop';
import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, Injector, afterNextRender, computed, effect, inject, signal, untracked, viewChild, viewChildren } from '@angular/core';
import { PlaylistItem } from '../api/types';
import { PlayButtonComponent } from '../player/play-button.component';
import { Screen } from '../screen';
import { IgnoreHeldEnterDirective } from '../ignore-held-enter.directive';
import { KeyComponent } from '../key/key.component';
import { BpmMenuComponent } from './bpm-menu.component';
import { LabelChipsComponent } from './label-chips.component';
import { Move, edgeScroll } from './moving';
import { PlaylistAlertsComponent } from './playlist-alerts.component';
import { RowKey, otherEntryText, playlistRows } from './playlist-rows';
import { SetStore } from './set.store';

/** How long insert slots that just came or moved take no click: a second click of the gesture that brought them would insert. */
const SLOT_PAUSE_MS = 400;
/** How far the list scrolls per frame while the DJ drags at its edge: a long playlist (60 tracks) in some five seconds. */
const SCROLL_STEP_PX = 10;
/** How long the list takes no click once an insert or a removal shows: longer than the pause in a double-click (500 ms by default), as in `SetPageComponent`. */
const SHIELD_MS = 600;

/**
 * The left column: the source playlist, one row per item (its name, length and Refresh are above the columns: the page), numbered as in Spotify; a click selects the track, and an editable playlist has a remove
 * button per row. Its other entries (a local file, an episode, a track Spotify removed) sit between them at their own positions as greyed rows without buttons. A track's BPM is a button of its own, which corrects it. Hovering a row highlights all of it, play and remove buttons included. While there is a candidate and the playlist is editable, two dashed insert
 * slots sit directly above and below the selected track; new ones take no click for a moment (`slotsReady`). The rows scroll by themselves.
 * In an editable playlist every row starts with a handle: the DJ drags it (Angular CDK; at its edges the list scrolls), or shows
 * the track at another place with the arrow keys on it; Enter moves it there, Escape or leaving the handle puts it back.
 * After an insert or a removal another row can be under the pointer: for a moment the list takes no click, only the keyboard (`shield`).
 * An empty playlist says so in place of the rows, as does one whose tracks Spotify keeps closed.
 */
@Component({
  selector: 'app-source-playlist',
  imports: [BpmMenuComponent, CdkDrag, CdkDragHandle, CdkDropList, IgnoreHeldEnterDirective, KeyComponent, LabelChipsComponent, PlayButtonComponent, PlaylistAlertsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.playlist(); as playlist) {
      <section class="card">
      <h2 class="visually-hidden">Source playlist</h2>
      <app-playlist-alerts />
      @if (store.empty()) {
        <div class="nothing">
          <p class="nothing-title">This playlist is empty</p>
          @if (playlist.editable) {
            <p class="muted">Add a first track from your library. From then on you get matches by key and BPM.</p>
          }
        </div>
      } @else if (!playlist.itemsKnown) {
        <p class="nothing muted">Spotify does not show Flowkey the tracks of this playlist.</p>
      } @else {
      <p id="move-hint" class="visually-hidden">Drag, or press arrow up or down and then Enter.</p>
      <ol #list class="track-list scroll" role="list" cdkDropList cdkDropListLockAxis="y" cdkDropListAutoScrollDisabled (cdkDropListDropped)="dropped($event)">
        @for (row of rows(); track row.key) {
          @if (row.kind === 'other') {
            @let other = text(row.entry);
            <li class="item track-row other">
              <span class="lead"></span>
              <div class="row">
                <span class="number muted">{{ row.sourcePosition + 1 }}</span>
                <span class="track"><span class="name"><span class="title" [title]="other.title">{{ other.title }}</span> <span class="artists muted">{{ other.detail }}</span></span></span>
                <span class="visually-hidden">{{ other.reason }}</span>
              </div>
              <span class="tail"></span>
            </li>
          } @else {
          @let item = row.item;
          @let selected = item.position === store.selected();
          @let slots = playlist.editable && selected ? store.candidate() : null;
          <!-- The insert slots belong to the selected track, so they are in its row: they go along when it is dragged, and a place counts tracks only. -->
          <li class="entry" cdkDrag cdkDragPreviewContainer="parent" [cdkDragDisabled]="!playlist.editable || store.changing()" (cdkDragStarted)="startDrag()" (cdkDragMoved)="dragged($event)" (cdkDragReleased)="draggedTo.set(null)">
            @if (slots) {
              <div class="slot-row">
                <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-disabled]="slotsReady() ? null : true" [title]="slots.title" [attr.aria-label]="'Insert ' + slots.title + ' above ' + item.title"
                  (click)="insert('above', $event)">+ Insert here: <strong>{{ slots.title }}</strong></button>
              </div>
            }
            <div class="item track-row" [class.selected]="selected" [class.moving]="item.position === store.moving()?.to">
              @if (playlist.editable) {
                <button #handle type="button" class="handle" cdkDragHandle [attr.aria-label]="'Move ' + item.title" aria-describedby="move-hint" [attr.aria-disabled]="store.changing() ? true : null"
                  (pointerdown)="grab(item)" (keydown)="key($event, item)" (blur)="leave()"><svg width="10" height="16" viewBox="0 0 10 16" fill="currentColor" aria-hidden="true"><circle cx="2" cy="2" r="1.6"/><circle cx="8" cy="2" r="1.6"/><circle cx="2" cy="8" r="1.6"/><circle cx="8" cy="8" r="1.6"/><circle cx="2" cy="14" r="1.6"/><circle cx="8" cy="14" r="1.6"/></svg></button>
              }
              <app-play-button [track]="item" [playlistId]="playlist.id" />
              <div class="main">
              <button #rowButton type="button" class="row" appIgnoreHeldEnter [class.selected]="selected" [attr.aria-pressed]="selected"
                (click)="store.select(item.position)">
                <span class="number muted">{{ item.sourcePosition + 1 }}</span>
                <span class="track"><span class="name"><span class="title" [title]="item.title">{{ item.title }}</span> <span class="artists muted" [title]="item.artists.join(', ')">{{ item.artists.join(', ') }}</span></span> <app-label-chips [labels]="item.labels" /></span>
              </button>
              <app-key [code]="item.key" />
              <app-bpm-menu class="bpm" [track]="item" />
              </div>
              @if (playlist.editable) {
                <button type="button" class="remove btn ghost icon" [disabled]="store.changing()" [attr.aria-label]="'Remove ' + item.title"
                  (click)="store.remove(item.position)"></button>
              }
            </div>
            @if (slots) {
              <div class="slot-row">
                <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-disabled]="slotsReady() ? null : true" [title]="slots.title" [attr.aria-label]="'Insert ' + slots.title + ' below ' + item.title"
                  (click)="insert('below', $event)">+ Insert here: <strong>{{ slots.title }}</strong></button>
              </div>
            }
          </li>
          }
        }
      </ol>
      }
      <p class="visually-hidden" role="status">{{ said() }}</p>
      </section>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; container-type: inline-size; }
    .card { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
    .card > * { flex: none; }
    .card > .track-list { flex: 0 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
    .nothing { padding: 28px 20px; max-width: 46ch; }
    .nothing-title { margin-bottom: var(--space-2); font-size: 18px; font-weight: 800; line-height: 1.2; }
    .lead { flex: none; width: var(--touch); }
    .tail { flex: none; width: var(--icon-width, var(--touch)); }
    .slot-row { padding: 3px 0; }
    .slot {
      display: block; width: 100%; min-height: var(--touch-large); padding: var(--space-1) 10px; font: inherit; font-weight: 600; text-align: center; overflow-wrap: anywhere;
      border: 2px dashed var(--accent); border-radius: var(--radius-control); background: none; color: var(--accent); cursor: pointer;
    }
    .slot:hover:not(:disabled) { background: var(--surface-hover); }
    .slot:disabled { opacity: 0.6; cursor: wait; }
    .item { display: flex; align-items: center; }
    .handle {
      flex: none; width: 28px; min-height: var(--touch-large); padding: 0; display: grid; place-items: center; border: 0; border-radius: var(--radius-control);
      background: none; color: var(--text-muted); cursor: grab; touch-action: none; user-select: none; -webkit-touch-callout: none;
    }
    .handle:hover, .moving .handle { color: var(--text); }
    .handle[aria-disabled] { opacity: 0.6; cursor: wait; }
    /* Shown at another place with the arrow keys, not moved yet. */
    .moving:not(.selected) { background: var(--surface-raised); }
    /* The row under the DJ's finger, and its new place: as high as the row, so the others do not jump, with a line where it lands; the row is a little smaller, so the line shows beside it. */
    .cdk-drag-preview { cursor: grabbing; }
    .cdk-drag-preview .track-row { background: var(--surface-raised); box-shadow: var(--shadow); transform: scale(0.95); }
    .cdk-drag-preview .slot-row { visibility: hidden; }
    .cdk-drag-placeholder { position: relative; }
    .cdk-drag-placeholder > * { visibility: hidden; }
    .cdk-drag-placeholder::after { content: ''; position: absolute; inset: calc(50% - 2px) 0 auto; height: 4px; border-radius: 4px; background: var(--accent); }
    .remove { flex: none; font-size: 18px; }
    .remove::before { content: '×'; }
    .remove:hover:not(:disabled) { color: var(--danger); }
    .main { flex: 1; min-width: 0; display: grid; grid-template-columns: minmax(0, 1fr) auto 44px; gap: 6px; align-items: center; }
    /* The button of the track goes on under the key beside it, so a click there selects the track too. The BPM is a button of its own: it comes later, so it is on top. */
    button.row { position: relative; }
    button.row::after { content: ''; position: absolute; inset: 0 -54px 0 100%; }
    .row {
      flex: 1; min-width: 0; min-height: var(--touch-large); display: grid; grid-template-columns: 28px minmax(0, 1fr); gap: 6px; align-items: center; padding: var(--space-1);
      border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer;
    }
    .number { font-size: var(--text-sm); text-align: right; padding-right: var(--space-1); }
    app-key { min-width: 48px; font-size: var(--text-md); text-align: center; }
    .item.other:hover { background: none; }
    .item.other .row { cursor: default; }
    .item.other .title { color: var(--text-muted); font-weight: 400; }
    .track { display: flex; align-items: center; gap: var(--space-2); --chips-width: 45%; min-width: 0; }
    .name { flex: 1; min-width: 0; }
    /* A narrow column keeps its width for the title: the labels go under it, the buttons closer together. */
    @container (max-width: 480px) {
      .remove, .tail { --icon-width: 28px; }
      .handle { width: 24px; }
      .main { gap: 4px; }
      .row { grid-template-columns: 22px minmax(0, 1fr); gap: 4px; }
      .track { --chips-width: 100%; flex-direction: column; align-items: stretch; gap: 3px; }
      .name { flex: none; }
    }
    /* For a finger every button is as wide as it is high. In a narrow column the BPM goes under the key, and the artists and labels under the title. */
    @media (pointer: coarse) { .handle { width: var(--touch); } }
    @container (max-width: 480px) {
      @media (pointer: coarse) {
        .remove, .tail { --icon-width: var(--touch); }
        .handle { width: var(--touch); margin-left: -8px; }
        .main { --bpm-height: 24px; grid-template: auto auto 1fr / minmax(0, 1fr) 52px; gap: 0 6px; padding: 2px 0; }
        .row { grid-area: 1 / 1 / 4; align-self: start; align-content: start; grid-template-columns: auto minmax(0, 1fr); gap: 2px 6px; padding: 2px 0 2px 10px; }
        .track, .name { display: contents; }
        .number { grid-area: 1 / 1; align-self: baseline; min-width: 2.2ch; padding-right: 0; text-align: left; }
        .title { grid-area: 1 / 2; align-self: baseline; }
        .artists { grid-area: 2 / 2; }
        app-key { grid-area: 1 / 2; min-width: 0; padding-right: var(--space-1); text-align: right; }
        .bpm { grid-area: 2 / 2; align-self: start; justify-self: end; }
        app-label-chips { display: block; grid-area: 3 / 2; margin: 2px -56px 0 0; }
        app-label-chips:empty { display: none; }
      }
    }
  `,
})
export class SourcePlaylistComponent {
  protected readonly store = inject(SetStore);
  private readonly injector = inject(Injector);
  private readonly destroyRef = inject(DestroyRef);
  /** Its items and other entries in Spotify's order: what the list shows, numbered as in Spotify. The rows keep their elements when a track moves. */
  protected readonly rows = computed(() => {
    const playlist = this.store.playlist();
    const keys = this.store.rowKeys();
    return (playlist === null ? [] : playlistRows(playlist)).map((row) => ({
      ...row,
      key: row.kind === 'item' ? keys[playlist?.items.indexOf(row.item) ?? 0] : row.sourcePosition,
    }));
  });
  protected readonly text = otherEntryText;

  /**
   * Selecting a track or picking a candidate puts slots between the rows, right under the pointer: the second click of a
   * double-click lands on one. So new and moved slots wait SLOT_PAUSE_MS, without looking different; so do those a narrow
   * screen brings into view, which can be there since the DJ played the track.
   */
  protected readonly slotsReady = signal(false);

  /** What a screen reader hears about a move. */
  protected readonly said = signal('');

  private readonly handles = viewChildren<ElementRef<HTMLButtonElement>>('handle');
  private readonly rowButtons = viewChildren<ElementRef<HTMLButtonElement>>('rowButton');
  /** On a narrow screen: how often the DJ came here from the matches (`showSlots`). */
  private readonly arrivals = signal(0);
  private readonly screen = inject(Screen);
  private readonly list = viewChild<ElementRef<HTMLElement>>('list');
  /** How high on the screen the DJ holds the track the DJ drags; null when the DJ drags none. */
  protected readonly draggedTo = signal<number | null>(null);
  /** The width of the window when the DJ started to drag. */
  private dragWidth = 0;
  /** On the clock of `performance.now()`. */
  private shieldedUntil = 0;

  constructor() {
    effect((onCleanup) => {
      this.store.playlist();
      this.store.selected();
      this.store.candidate();
      this.arrivals();
      this.slotsReady.set(false);
      const timer = setTimeout(() => this.slotsReady.set(true), SLOT_PAUSE_MS);
      onCleanup(() => clearTimeout(timer));
    });

    // From the moment the new list shows, however long the answer took. Not after a move: no click of the DJ's is on its way then.
    let otherRows = false;
    effect(() => {
      if (this.store.changing()) {
        otherRows = untracked(this.store.moving) === null;
      } else if (otherRows) {
        otherRows = false;
        this.shieldedUntil = performance.now() + SHIELD_MS;
      }
    });
    const host = inject<ElementRef<HTMLElement>>(ElementRef).nativeElement;
    for (const type of ['mousedown', 'click'] as const) {
      host.addEventListener(type, (event) => this.shield(event), { capture: true });
    }
  }

  /** The second tap of a double-tap ends here, before a button in the list gets it, and leaves the focus where it is. A click of the keyboard (`detail` 0) goes on. */
  private shield(event: MouseEvent): void {
    if (event.detail > 0 && performance.now() < this.shieldedUntil) {
      event.preventDefault();
      if (event.type === 'click') {
        event.stopPropagation();
      }
    }
  }

  /** The focus goes to the selected track, which has the insert slots around it. False when there is none. */
  focusSelected(): boolean {
    const row = this.selectedRow();
    row?.focus({ preventScroll: true });
    return row !== undefined;
  }

  /**
   * On a narrow screen, where the matches took the place of the playlist: the selected track with the insert slots in the middle
   * when the DJ comes back here, and in view when the DJ selects another track.
   */
  showSlots(cameBack: boolean): void {
    if (cameBack) {
      this.arrivals.update((count) => count + 1);
    }
    this.selectedRow()?.closest('li')?.scrollIntoView({ block: cameBack ? 'center' : 'nearest' });
  }

  /** `detail` counts the clicks of one gesture (0 from the keyboard): it still tells a double-click slower than the pause. */
  protected async insert(where: 'above' | 'below', click: MouseEvent): Promise<void> {
    if (!this.slotsReady() || click.detail > 1) {
      return;
    }
    await this.store.insert(where);
    if (this.screen.narrow() && !this.destroyRef.destroyed) {
      afterNextRender(() => {
        this.selectedRow()?.scrollIntoView({ block: 'nearest' });
        if (document.activeElement === document.body) {
          this.focusSelected(); // the slot the DJ pressed is gone
        }
      }, { injector: this.injector });
    }
  }

  private selectedRow(): HTMLButtonElement | undefined {
    return this.rowButtons()[this.store.selected() ?? -1]?.nativeElement;
  }

  /** The mouse or a finger goes to another handle than the one of the track the DJ previews: that one is back first. */
  protected grab(item: PlaylistItem): void {
    if (this.store.moving()?.to !== item.position) {
      this.store.cancelMove();
    }
  }

  /** At an edge the list scrolls until the DJ leaves the edge or lets go. The CDK can do it too, but only within 5% of the list's height: too little in a low one. */
  protected dragged({ pointerPosition }: CdkDragMove): void {
    const scrolling = this.draggedTo() !== null;
    this.draggedTo.set(pointerPosition.y);
    if (!scrolling) {
      this.scrollAtEdge();
    }
  }

  private scrollAtEdge(): void {
    const y = this.draggedTo();
    const list = this.list()?.nativeElement;
    if (y !== null && list !== undefined && !this.destroyRef.destroyed) {
      list.scrollTop += edgeScroll(y, list.getBoundingClientRect()) * SCROLL_STEP_PX;
      requestAnimationFrame(() => this.scrollAtEdge());
    }
  }

  protected startDrag(): void {
    this.dragWidth = window.innerWidth;
    this.store.startDrag();
  }

  /**
   * The drop counts tracks, on screen. A cancelled touch (a call comes in, the browser takes over) puts it back. So does a window that got another width
   * while the DJ dragged (the DJ turned the screen), or a list that went out of sight: the CDK counts with the places the rows had before.
   */
  protected dropped({ previousIndex, currentIndex, event }: CdkDragDrop<unknown>): void {
    const move = { from: this.store.moving()?.from ?? previousIndex, to: currentIndex };
    if (event.type === 'touchcancel' || window.innerWidth !== this.dragWidth || this.outOfSight()) {
      this.store.cancelMove();
    } else {
      void this.move(move, previousIndex);
    }
  }

  private outOfSight(): boolean {
    const list = this.list()?.nativeElement;
    return list === undefined || getComputedStyle(list).visibility === 'hidden';
  }

  protected key(event: KeyboardEvent, item: PlaylistItem): void {
    const move = this.store.moving();
    const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
    if (this.store.changing()) {
      return;
    }
    if (step !== undefined) {
      event.preventDefault(); // the list does not scroll
      this.preview({ from: move?.from ?? item.position, to: (move?.to ?? item.position) + step }, item);
    } else if (move !== null && event.key === 'Enter') {
      event.preventDefault();
      void this.move(move, move.to);
    } else if (move !== null && event.key === 'Escape') {
      event.preventDefault();
      this.putBack(move);
      this.focusHandle(this.store.rowKeys()[move.from]);
    }
  }

  /**
   * The focus left the handle. Not when only the row moved: then the handle has it back by now (`focusHandle`). Where the DJ went can
   * be in a row that goes back now, which takes the focus away: it gets it again. The DJ can also have left the whole playlist.
   */
  protected leave(): void {
    setTimeout(() => {
      if (this.destroyRef.destroyed) {
        return;
      }
      const move = this.store.moving();
      const now = document.activeElement;
      if (move !== null && !this.store.changing() && this.handles()[move.to]?.nativeElement !== now) {
        this.putBack(move);
        afterNextRender(() => {
          if (now instanceof HTMLElement && document.activeElement === document.body) {
            now.focus({ preventScroll: true });
          }
        }, { injector: this.injector });
      }
    });
  }

  private preview(move: Move, item: PlaylistItem): void {
    const last = this.handles().length - 1;
    if (move.to < 0 || move.to > last) {
      return;
    }
    this.store.previewMove(move);
    this.said.set(`${item.title}: place ${move.to + 1} of ${last + 1}. Enter moves it there, Escape puts it back.`);
    this.focusHandle(this.store.rowKeys()[move.to]);
  }

  private putBack(move: Move): void {
    const title = this.store.playlist()?.items[move.to]?.title;
    this.store.cancelMove();
    this.said.set(`${title} is back at place ${move.from + 1}.`);
  }

  private async move(move: Move, shownAt: number): Promise<void> {
    const row = this.store.rowKeys()[shownAt];
    const title = this.store.playlist()?.items[shownAt]?.title;
    const moving = this.store.move(move);
    this.focusHandle(row);
    if (await moving) {
      this.said.set(`${title} moved to place ${move.to + 1}.`);
    }
    this.focusHandle(row);
  }

  /**
   * The handle of the moved row keeps the focus, wherever the row goes: the browser takes it away from an element that
   * moves in the page. Not when the DJ put it somewhere else meanwhile.
   */
  private focusHandle(row: RowKey | undefined): void {
    if (this.destroyRef.destroyed) {
      return; // the DJ went to another playlist while Spotify moved it
    }
    afterNextRender(() => {
      const handle = this.handles()[this.store.rowKeys().indexOf(row ?? {})]?.nativeElement;
      if (handle !== undefined && (document.activeElement === document.body || document.activeElement === handle)) {
        handle.focus({ preventScroll: true });
        handle.scrollIntoView({ block: 'nearest' });
      }
    }, { injector: this.injector });
  }
}
