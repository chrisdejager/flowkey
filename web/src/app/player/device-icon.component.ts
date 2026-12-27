import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { DeviceKind } from '../api/types';

/**
 * The icon of a kind of device (computer, phone, speaker, TV), in the device button and the device menu; a note for any
 * other kind, and for no device yet. Decorative: the button or row around it says the name.
 */
@Component({
  selector: 'app-device-icon',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" [attr.data-kind]="kind() ?? 'none'">
      @switch (kind()) {
        @case ('computer') {
          <rect x="4" y="5" width="16" height="11" rx="1.5" /><path d="M2 19h20" />
        }
        @case ('phone') {
          <rect x="7" y="2" width="10" height="20" rx="2" /><path d="M11 18h2" />
        }
        @case ('speaker') {
          <rect x="6" y="3" width="12" height="18" rx="2" /><circle cx="12" cy="14" r="3" /><circle cx="12" cy="7" r="1" />
        }
        @case ('tv') {
          <rect x="3" y="5" width="18" height="12" rx="1.5" /><path d="M8 21h8" />
        }
        @default {
          <path d="M9 18V5l11-2v13" /><circle cx="6" cy="18" r="3" /><circle cx="17" cy="16" r="3" />
        }
      }
    </svg>
  `,
  styles: `
    :host { display: inline-flex; }
    svg { fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
  `,
})
export class DeviceIconComponent {
  /** Null: no device known yet. */
  readonly kind = input.required<DeviceKind | null>();
}
