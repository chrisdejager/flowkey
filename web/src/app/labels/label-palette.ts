import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';

/** A label as the filter needs it: the id the API filters on and the name the DJ reads. */
export interface PaletteLabel {
  readonly id: string;
  readonly name: string;
}

/** The DJ's labels in sort order, so a label has the same chip colour on every screen and the filter lists them in their order. */
@Injectable({ providedIn: 'root' })
export class LabelPalette {
  private readonly api = inject(FlowkeyApi);
  private readonly order = signal<ReadonlyMap<string, number>>(new Map());
  private readonly labelsState = signal<readonly PaletteLabel[]>([]);

  /** The DJ's labels in the order the DJ made them; none until loaded. */
  readonly labels = this.labelsState.asReadonly();

  /** The sort order of a label by name; -1 when unknown. */
  indexOf(name: string): number {
    return this.order().get(name) ?? -1;
  }

  /** Loads the DJ's labels; chips stay neutral when that fails, nothing else depends on it. */
  async load(): Promise<void> {
    try {
      const labels = await this.api.labels();
      this.labelsState.set(labels.map(({ id, name }) => ({ id, name })));
      this.order.set(new Map(labels.map((label, index) => [label.name, index])));
    } catch {
      // neutral chips
    }
  }
}
