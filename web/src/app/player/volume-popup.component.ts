import { ChangeDetectionStrategy, Component, ElementRef, Injector, afterNextRender, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { PlayerStore } from './player.store';

const OWN_VOLUME = 'This device sets its own volume';

let popups = 0;

/**
 * The speaker button on the right of the player bar (design option B), labelled and titled "Volume <n>%": it opens a
 * vertical slider above it at the volume of the device it plays on, with the number under it. The number follows her
 * hand while she drags; Flowkey sends the volume once, when she lets go (the change event). Refused, the slider goes
 * back to the device's volume. A newer answer from Spotify naming another volume moves the slider, but not while she
 * drags. Disabled, and closed, while Spotify named no device, on a device that sets its own volume (titled "This
 * device sets its own volume"), and with the rest of the bar while it is frozen. Escape, a click outside or Tab closes
 * it; Escape gives the focus back to the button.
 */
@Component({
  selector: 'app-volume-popup',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '(document:click)': 'outside($event)' },
  template: `
    <button #toggle type="button" class="btn icon" [attr.aria-label]="label()" [attr.title]="label()" [attr.aria-expanded]="open()"
      [attr.aria-controls]="open() ? id : null" [disabled]="unavailable()" (click)="toggleSlider()">
      <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9z" /><path d="M16 9a4 4 0 0 1 0 6" /></svg>
    </button>
    @if (open()) {
      <div class="pop" tabindex="-1" [id]="id" (keydown)="key($event)">
        <input #slider type="range" min="0" max="100" step="1" aria-label="Volume" [value]="shown()" (input)="drag($event)" (change)="release($event)" />
        <span class="number muted mono sub">{{ shown() }}</span>
      </div>
    }
  `,
  styles: `
    :host { position: relative; display: inline-flex; }
    .btn:disabled { opacity: 0.5; cursor: default; }
    svg { fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    .pop {
      position: absolute; right: 0; bottom: calc(100% + var(--space-2)); z-index: 20; display: flex; flex-direction: column; align-items: center;
      gap: var(--space-2); padding: var(--space-3) var(--space-2); background: var(--surface-raised); border: 1px solid var(--border-control);
      border-radius: var(--radius-card); box-shadow: 0 8px 24px rgb(0 0 0 / 45%);
    }
    input { writing-mode: vertical-lr; direction: rtl; height: 120px; margin: 0; accent-color: var(--accent); }
  `,
})
export class VolumePopupComponent {
  private readonly player = inject(PlayerStore);
  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly injector = inject(Injector);
  /** True while the bar is frozen: the button waits, and an open slider closes. */
  readonly disabled = input(false);

  protected readonly id = `volume-${++popups}`;
  private readonly toggle = viewChild.required<ElementRef<HTMLButtonElement>>('toggle');
  private readonly slider = viewChild<ElementRef<HTMLInputElement>>('slider');
  protected readonly open = signal(false);
  /** Where the thumb is while she drags it, and until Spotify answered her release; null otherwise. */
  private readonly dragged = signal<number | null>(null);
  /** The device's volume; null without a device or on one that sets its own. */
  private readonly volume = computed(() => this.player.device()?.volumePercent ?? null);
  protected readonly shown = computed(() => this.dragged() ?? this.volume() ?? 0);
  protected readonly unavailable = computed(() => this.disabled() || this.volume() === null);
  protected readonly label = computed(() => {
    const device = this.player.device();
    if (device === null) {
      return 'Volume';
    }
    return device.volumePercent === null ? OWN_VOLUME : `Volume ${device.volumePercent}%`;
  });

  constructor() {
    effect(() => {
      if (this.unavailable()) {
        untracked(() => this.open.set(false));
      }
    });
  }

  /** Opening puts the focus on the slider, so the arrows move it at once. */
  protected toggleSlider(): void {
    if (this.open()) {
      this.open.set(false);
      return;
    }
    this.open.set(true);
    afterNextRender(() => this.slider()?.nativeElement.focus(), { injector: this.injector });
  }

  protected outside(event: Event): void {
    if (this.open() && !this.host.nativeElement.contains(event.target as Node)) {
      this.open.set(false);
    }
  }

  /** Escape closes with the focus back on the button; Tab leaves and closes. The arrows are the slider's own. */
  protected key(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
      event.preventDefault();
      this.open.set(false);
      this.toggle().nativeElement.focus();
    } else if (event.key === 'Tab') {
      this.open.set(false);
    }
  }

  /** While she drags only the thumb and the number follow her hand. */
  protected drag(event: Event): void {
    this.dragged.set(Number((event.target as HTMLInputElement).value));
  }

  /** She let go: the volume is sent once; then the slider shows the device's volume, hers once Spotify accepted it. */
  protected async release(event: Event): Promise<void> {
    await this.player.setVolume(Number((event.target as HTMLInputElement).value));
    this.dragged.set(null);
  }
}
