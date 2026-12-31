import { ChangeDetectionStrategy, Component, ElementRef, Injector, afterNextRender, computed, effect, inject, input, output, signal, untracked, viewChild } from '@angular/core';
import { FocusService } from './focus.service';
import { PlayerStore } from './player.store';

const OWN_VOLUME = 'This device sets its own volume';

/** What the button opens: nothing (frozen, or before Spotify named a device), the note, or the slider. */
type Mode = 'off' | 'note' | 'slider';

let popups = 0;

/**
 * The speaker button on the right of the player bar (design option B), labelled and titled "Volume <n>%": it opens a
 * vertical slider above it at the volume of the device it plays on, with the number under it. The number follows the
 * DJ's hand while the DJ drags; Flowkey sends the volume when the DJ lets go (the change event; the store sends only
 * the newest while one is on its way, as the arrows let go at every press), and the thumb stays where the DJ put it
 * until the last one is answered. Refused, the slider goes back to the device's volume. A newer answer from Spotify
 * naming another volume moves the slider, but not while the DJ drags. On a device that sets its own volume (titled
 * "This device sets its own volume") the button is greyed but answers: a tap opens a note in its place, as a phone
 * shows no title. Disabled, and closed, while Spotify named no device and with the rest of the bar while it is frozen;
 * it also closes when the device comes to take a volume or to set its own. Escape, a click outside or Tab closes it;
 * Escape gives the focus back to the button. Closing forgets a drag the DJ did not let go of. When it closes by itself
 * while the window has focus and the focus was in the popup, or on the button that is now disabled, it says so
 * (`focusLost`), so the bar can give the focus to the device button.
 */
@Component({
  selector: 'app-volume-popup',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '(document:click)': 'outside($event)' },
  template: `
    <button #toggle type="button" class="btn icon" [attr.aria-label]="label()" [attr.title]="label()" [attr.aria-expanded]="open()"
      [attr.aria-controls]="open() ? id : null" [class.own]="mode() === 'note'" [disabled]="mode() === 'off'" (click)="togglePopup()">
      <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9z" /><path d="M16 9a4 4 0 0 1 0 6" /></svg>
    </button>
    @if (open()) {
      <div #pop class="pop" tabindex="-1" [id]="id" (keydown)="key($event)">
        @if (mode() === 'slider') {
          <input #slider type="range" min="0" max="100" step="1" aria-label="Volume" [value]="shown()" (input)="drag($event)" (change)="release($event)" />
          <span class="number muted sub">{{ shown() }}</span>
        } @else {
          <p class="note sub" role="status">{{ ownVolume }}. Change it on the device.</p>
        }
      </div>
    }
  `,
  styles: `
    :host { position: relative; display: inline-flex; }
    .btn:disabled, .btn.own { opacity: 0.5; }
    .btn:disabled { cursor: default; }
    svg { fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    .pop {
      position: absolute; right: 0; bottom: calc(100% + var(--space-2)); z-index: 20; display: flex; flex-direction: column; align-items: center;
      gap: var(--space-2); padding: var(--space-3) var(--space-2); background: var(--surface-raised); border: 1px solid var(--border-control);
      border-radius: var(--radius-card); box-shadow: var(--shadow);
    }
    .note { width: 200px; margin: 0; }
    input { writing-mode: vertical-lr; direction: rtl; height: 120px; margin: 0; accent-color: var(--accent); }
    @media (pointer: coarse) { input { width: var(--touch); } }
  `,
})
export class VolumePopupComponent {
  private readonly player = inject(PlayerStore);
  private readonly focus = inject(FocusService);
  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly injector = inject(Injector);
  /** True while the bar is frozen: the button waits, and an open slider closes. */
  readonly disabled = input(false);
  /** It closed by itself (frozen, or no volume to set any more) while the focus was in it and the window has focus. */
  readonly focusLost = output();

  protected readonly id = `volume-${++popups}`;
  private readonly toggle = viewChild.required<ElementRef<HTMLButtonElement>>('toggle');
  private readonly slider = viewChild<ElementRef<HTMLInputElement>>('slider');
  private readonly pop = viewChild<ElementRef<HTMLElement>>('pop');
  protected readonly ownVolume = OWN_VOLUME;
  protected readonly open = signal(false);
  /** Where the thumb is while the DJ drags it, and until Spotify answered their release; null otherwise. */
  private readonly dragged = signal<number | null>(null);
  /** The last volume the DJ let go of, until the store sent every volume the DJ set; null when none is on its way. */
  private released: number | null = null;
  /** The device's volume; null without a device or on one that sets its own. */
  private readonly volume = computed(() => this.player.device()?.volumePercent ?? null);
  protected readonly shown = computed(() => this.dragged() ?? this.volume() ?? 0);
  protected readonly mode = computed<Mode>(() => {
    if (this.disabled() || this.player.device() === null) {
      return 'off';
    }
    return this.volume() === null ? 'note' : 'slider';
  });
  protected readonly label = computed(() => {
    const device = this.player.device();
    if (device === null) {
      return 'Volume';
    }
    return device.volumePercent === null ? OWN_VOLUME : `Volume ${device.volumePercent}%`;
  });

  constructor() {
    effect(() => {
      const mode = this.mode();
      untracked(() => {
        const active = document.activeElement;
        // The button keeps the focus while it still answers; the popup is gone either way.
        const hadFocus = this.host.nativeElement.contains(active) && (mode === 'off' || active !== this.toggle().nativeElement);
        this.close();
        if (hadFocus && this.focus.focused()) {
          this.focusLost.emit();
        }
      });
    });
  }

  /** Opening puts the focus on the slider, so the arrows move it at once; on the note, so Escape closes it. */
  protected togglePopup(): void {
    if (this.open()) {
      this.close();
      return;
    }
    this.open.set(true);
    afterNextRender(() => (this.slider() ?? this.pop())?.nativeElement.focus(), { injector: this.injector });
  }

  protected outside(event: Event): void {
    if (this.open() && !this.host.nativeElement.contains(event.target as Node)) {
      this.close();
    }
  }

  /** Escape closes with the focus back on the button; Tab leaves and closes. The arrows are the slider's own. */
  protected key(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
      event.preventDefault();
      this.close();
      this.toggle().nativeElement.focus();
    } else if (event.key === 'Tab') {
      this.close();
    }
  }

  /** Closes; a drag the DJ did not let go of is forgotten, one on its way stays until it is answered. */
  private close(): void {
    this.open.set(false);
    if (this.released === null) {
      this.dragged.set(null);
    }
  }

  /** While the DJ drags only the thumb and the number follow their hand. */
  protected drag(event: Event): void {
    this.dragged.set(Number((event.target as HTMLInputElement).value));
  }

  /**
   * The DJ let go: the volume is sent. Once the store sent every volume the DJ set, the slider shows the device's
   * volume (the DJ's once Spotify accepted it), unless the DJ dragged on meanwhile.
   */
  protected async release(event: Event): Promise<void> {
    const percent = Number((event.target as HTMLInputElement).value);
    this.released = percent;
    // Every release the DJ made meanwhile awaits the same sending, so all of them come back here together.
    await this.player.setVolume(percent);
    this.released = null;
    if (!this.open() || this.dragged() === percent) {
      this.dragged.set(null);
    }
  }
}
