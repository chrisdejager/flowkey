import { ChangeDetectionStrategy, Component, OnInit, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Label, PlaylistSummary } from '../api/types';
import { labelChipClass } from './label-colour';
import { CommandFailure, LabelsStore } from './labels.store';

/**
 * Route /labels: her labels with the playlists that feed them. A track has a label when it is in one of its
 * playlists, so a rhythm kept in one playlist per year is one label with several playlists (US2).
 */
@Component({
  selector: 'app-labels-page',
  imports: [RouterLink],
  providers: [LabelsStore],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <nav class="back"><a class="btn ghost" routerLink="/">All playlists</a></nav>
    <h1 class="visually-hidden">Labels</h1>
    @if (store.failure(); as failure) {
      <p class="alert" role="alert">
        Could not load your labels.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (store.labels(); as labels) {
      <section class="card">
      <div class="card-head"><h2>Your labels</h2><span class="muted sub">{{ labels.length }} {{ labels.length === 1 ? 'label' : 'labels' }}</span></div>
      <div class="intro"><p class="note">A track gets a label when it is in one of the label's playlists. Link this year's playlist next to last year's.</p></div>
      @if (store.error(); as failure) {
        <p role="alert">
          {{ message(failure) }}
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      }
      <ul class="labels">
        @for (label of labels; track label.id; let order = $index) {
          <li>
            <h2><span class="chip name" [class]="chipClass(order)">{{ label.name }}</span></h2>
            <ul class="linked">
              @for (playlist of label.playlists; track playlist.id) {
                <li>
                  {{ playlist.name }}
                  <button type="button" class="x" [disabled]="store.busy()" [attr.aria-label]="'Unlink ' + playlist.name + ' from ' + label.name"
                    (click)="store.unlink(label.id, playlist.id)">×</button>
                </li>
              } @empty {
                <li class="none muted">No playlists linked yet.</li>
              }
            </ul>
            @let available = unlinked(label);
            @if (available.length > 0) {
              <select [disabled]="store.busy()" [attr.aria-label]="'Link a playlist to ' + label.name" (change)="link($event, label.id)">
                <option value="">Link a playlist…</option>
                @for (playlist of available; track playlist.id) {
                  <option [value]="playlist.id">{{ playlist.name }}</option>
                }
              </select>
            }
          </li>
        } @empty {
          <li class="none muted">No labels yet. Create the first one below.</li>
        }
      </ul>
      <form (submit)="create($event, name)">
        <input #name type="text" maxlength="40" placeholder="New label, e.g. Flowing" aria-label="Name of the new label" [disabled]="store.busy()" />
        <button type="submit" class="btn" [disabled]="store.busy()">Create label</button>
      </form>
      </section>
    } @else {
      <p class="muted">Loading your labels…</p>
    }
  `,
  styles: `
    :host { display: block; }
    .back { margin-bottom: var(--space-3); }
    ul { list-style: none; margin: 0; padding: 0; }
    .intro { padding: 14px 18px; border-bottom: 1px solid var(--border); }
    .alert { padding: var(--space-3) 18px; }
    .labels > li { display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: var(--space-4); align-items: start; padding: var(--space-4) 18px; border-bottom: 1px solid var(--border-row); }
    .labels > li.none { display: block; }
    .name { font-size: var(--text-md); padding: 4px 10px; }
    .linked { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; }
    .linked > li { display: inline-flex; align-items: center; gap: 4px; font-size: var(--text-md); background: var(--surface-raised); border: 1px solid #2f343c; border-radius: var(--radius-control); padding: 0 0 0 10px; min-height: var(--touch); }
    .linked > li.none { background: none; border: 0; padding: 0; }
    .x { font: inherit; width: var(--touch); height: var(--touch); border: 0; background: transparent; color: var(--text-muted); cursor: pointer; }
    .x:hover:not(:disabled) { color: var(--danger); }
    select { grid-column: 2; justify-self: start; min-height: var(--touch); font-size: var(--text-md); }
    form { display: flex; flex-wrap: wrap; gap: 10px; padding: var(--space-4) 18px; border-top: 1px solid var(--border); }
    input { flex: 1 1 220px; min-width: 0; }
    @media (max-width: 560px) {
      .labels > li { grid-template-columns: 1fr; gap: 10px; }
      select { grid-column: 1; }
    }
  `,
})
export class LabelsPageComponent implements OnInit {
  protected readonly store = inject(LabelsStore);

  ngOnInit(): void {
    void this.store.load();
  }

  protected chipClass(order: number): string {
    return labelChipClass(order);
  }

  /** Her playlists that do not feed this label yet. */
  protected unlinked(label: Label): readonly PlaylistSummary[] {
    const linked = new Set(label.playlists.map((playlist) => playlist.id));
    return this.store.playlists().filter((playlist) => !linked.has(playlist.id));
  }

  protected link(event: Event, labelId: string): void {
    const choice = event.target as HTMLSelectElement;
    if (choice.value !== '') {
      void this.store.link(labelId, choice.value);
    }
  }

  protected async create(event: Event, input: HTMLInputElement): Promise<void> {
    event.preventDefault();
    if (await this.store.create(input.value)) {
      input.value = '';
    }
  }

  protected message(failure: CommandFailure): string {
    switch (failure.code) {
      case 'label_name_taken':
        return `You already have a label "${failure.name}".`;
      case 'invalid_label_name':
        return 'A label name has 1 to 40 characters.';
      default:
        return 'Could not change the labels.';
    }
  }
}
