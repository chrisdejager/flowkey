import { ChangeDetectionStrategy, Component, ElementRef, Injector, afterNextRender, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { ListedDevice } from '../api/types';
import { DeviceIconComponent } from './device-icon.component';
import { PlayerStore } from './player.store';

/**
 * The device button on the right of the player bar (design option B): the kind of device it plays on, labelled and
 * titled "Play on: <name>". It opens a menu above it that asks Spotify once for her devices ("Play on", kind and name
 * per device, the one it plays on checked, a device that takes no commands greyed "takes no commands"; no device: "No
 * Spotify app is open. …"). Choosing another one moves what plays there; with nothing playing, the next play goes
 * there. Disabled, and closed, with the rest of the bar while it is frozen. Escape, a click outside, Tab or a choice
 * closes it; Escape and a choice give the focus back to the button.
 */
@Component({
  selector: 'app-device-menu',
  imports: [DeviceIconComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '(document:click)': 'outside($event)' },
  template: `
    @let device = player.device();
    <button #toggle type="button" class="btn icon" aria-haspopup="menu" [attr.aria-label]="label()" [attr.title]="label()" [attr.aria-expanded]="open()"
      [disabled]="disabled()" (click)="toggleMenu()">
      <app-device-icon [kind]="device?.kind ?? null" />
    </button>
    @if (open()) {
      @let devices = player.devices();
      <div #menu class="menu" role="menu" aria-label="Play on" tabindex="-1" (keydown)="key($event)">
        <div class="head muted sub" aria-hidden="true">Play on</div>
        @if (devices === 'loading') {
          <p class="note">Asking Spotify…</p>
        } @else if (devices === 'failed') {
          <p class="note">Could not ask Spotify for your devices.</p>
        } @else {
          @for (listed of devices; track listed.id) {
            <button type="button" role="menuitemradio" [attr.aria-checked]="listed.active" [class.on]="listed.active" [disabled]="!listed.takesCommands"
              (click)="choose(listed)">
              <app-device-icon [kind]="listed.kind" />
              <span class="name">{{ listed.name }}</span>
              @if (listed.active) {
                <span class="check" aria-hidden="true">✓</span>
              }
              @if (!listed.takesCommands) {
                &ngsp;<small>takes no commands</small>
              }
            </button>
          } @empty {
            <p class="note">No Spotify app is open. Open Spotify on a device, then try again.</p>
          }
        }
      </div>
    }
  `,
  styles: `
    :host { position: relative; display: inline-flex; }
    .btn:disabled { opacity: 0.5; cursor: default; }
    .menu {
      position: absolute; right: 0; bottom: calc(100% + var(--space-2)); z-index: 20; width: 280px; display: flex; flex-direction: column; padding: var(--space-1);
      background: var(--surface-raised); border: 1px solid var(--border-control); border-radius: var(--radius-card); box-shadow: 0 8px 24px rgb(0 0 0 / 45%);
    }
    .head { padding: var(--space-2) var(--space-3) var(--space-1); }
    .note { margin: 0; padding: var(--space-2) var(--space-3) var(--space-3); }
    [role='menuitemradio'] {
      display: flex; align-items: center; gap: var(--space-3); min-height: var(--touch-large); padding: 0 var(--space-3); font: inherit; font-size: var(--text-md);
      text-align: left; color: var(--text); background: none; border: 0; border-radius: var(--radius-control); cursor: pointer;
    }
    [role='menuitemradio']:hover:not(:disabled), [role='menuitemradio']:focus-visible { background: var(--surface-hover); outline: none; }
    [role='menuitemradio'].on { color: var(--accent); }
    [role='menuitemradio']:disabled { color: var(--text-muted); cursor: default; }
    .check, small { margin-left: auto; }
    small { font-size: var(--text-sm); }
  `,
})
export class DeviceMenuComponent {
  protected readonly player = inject(PlayerStore);
  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly injector = inject(Injector);
  /** True while the bar is frozen: the button waits, and an open menu closes. */
  readonly disabled = input(false);

  private readonly toggle = viewChild.required<ElementRef<HTMLButtonElement>>('toggle');
  private readonly menu = viewChild<ElementRef<HTMLElement>>('menu');
  protected readonly open = signal(false);
  protected readonly label = computed(() => {
    const device = this.player.device();
    return device === null ? 'Choose a device to play on' : `Play on: ${device.name}`;
  });

  constructor() {
    effect(() => {
      if (this.disabled()) {
        untracked(() => this.open.set(false));
      }
    });
  }

  /** Opening asks Spotify for her devices, once per opening; the focus goes into the menu. */
  protected toggleMenu(): void {
    if (this.open()) {
      this.close(true);
      return;
    }
    this.open.set(true);
    void this.player.loadDevices();
    afterNextRender(() => this.menu()?.nativeElement.focus(), { injector: this.injector });
  }

  /** Closes the menu; with `refocus` the focus goes back to the button (Escape, a choice, the button again). */
  private close(refocus: boolean): void {
    this.open.set(false);
    if (refocus) {
      this.toggle().nativeElement.focus();
    }
  }

  protected outside(event: Event): void {
    if (this.open() && !this.host.nativeElement.contains(event.target as Node)) {
      this.close(false);
    }
  }

  /** Escape closes, Tab leaves (and closes); the arrows move between the devices that take commands. */
  protected key(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
      event.preventDefault();
      this.close(true);
    } else if (event.key === 'Tab') {
      this.close(false);
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const items = Array.from(this.menu()!.nativeElement.querySelectorAll<HTMLButtonElement>('[role=menuitemradio]:enabled'));
      const step = event.key === 'ArrowDown' ? 1 : items.length - 1;
      items[(items.indexOf(document.activeElement as HTMLButtonElement) + step) % items.length]?.focus();
    }
  }

  /** The device it plays on already: nothing to move. Another one: what plays moves there. */
  protected choose(device: ListedDevice): void {
    this.close(true);
    if (!device.active) {
      void this.player.playOn(device);
    }
  }
}
