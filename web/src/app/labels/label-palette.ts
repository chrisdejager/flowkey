import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';

/** Her label names in sort order, so a label has the same chip colour on every screen. */
@Injectable({ providedIn: 'root' })
export class LabelPalette {
  private readonly api = inject(FlowkeyApi);
  private readonly order = signal<ReadonlyMap<string, number>>(new Map());

  /** The sort order of a label by name; -1 when unknown. */
  indexOf(name: string): number {
    return this.order().get(name) ?? -1;
  }

  /** Loads her labels; chips stay neutral when that fails, nothing else depends on it. */
  async load(): Promise<void> {
    try {
      const labels = await this.api.labels();
      this.order.set(new Map(labels.map((label, index) => [label.name, index])));
    } catch {
      // neutral chips
    }
  }
}
