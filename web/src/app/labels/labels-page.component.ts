import { ChangeDetectionStrategy, Component, OnInit, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Label, PlaylistSummary } from '../api/types';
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
    <nav><a routerLink="/">All playlists</a></nav>
    <h1>Labels</h1>
    @if (store.failure(); as failure) {
      <p role="alert">
        Could not load your labels.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (store.labels(); as labels) {
      <p class="note">A track gets a label when it is in one of the label's playlists. Link this year's playlist next to last year's.</p>
      @if (store.error(); as failure) {
        <p role="alert">
          {{ message(failure) }}
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      }
      <ul class="labels">
        @for (label of labels; track label.id) {
          <li>
            <h2>{{ label.name }}</h2>
            <ul class="linked">
              @for (playlist of label.playlists; track playlist.id) {
                <li>
                  {{ playlist.name }}
                  <button type="button" [disabled]="store.busy()" [attr.aria-label]="'Unlink ' + playlist.name + ' from ' + label.name"
                    (click)="store.unlink(label.id, playlist.id)">×</button>
                </li>
              } @empty {
                <li class="none">No playlists linked yet.</li>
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
          <li class="none">No labels yet. Create the first one below.</li>
        }
      </ul>
      <form (submit)="create($event, name)">
        <input #name type="text" maxlength="40" placeholder="New label, e.g. Flowing" aria-label="Name of the new label" [disabled]="store.busy()" />
        <button type="submit" [disabled]="store.busy()">Create label</button>
      </form>
    } @else {
      <p>Loading your labels…</p>
    }
  `,
  styles: `
    :host { display: block; }
    nav { margin: 0.5rem 0; }
    h1 { font-size: 1.4rem; margin: 0.5rem 0; }
    h2 { font-size: 1.1rem; margin: 0 0 0.25rem; }
    ul { list-style: none; margin: 0; padding: 0; }
    .labels > li { border-bottom: 1px solid #eee; padding: 0.75rem 0; }
    .linked { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.5rem; }
    .linked > li { border: 1px solid #ccc; border-radius: 0.5rem; padding: 0 0 0 0.6rem; display: inline-flex; align-items: center; }
    .linked button { border: 0; background: none; font-size: 1.1rem; cursor: pointer; color: #a33; }
    .note, .none { color: #666; }
    [role='alert'] { color: #a33; }
    form { display: flex; gap: 0.5rem; margin-top: 1rem; }
    input { flex: 1; max-width: 22rem; padding: 0.4rem 0.6rem; }
  `,
})
export class LabelsPageComponent implements OnInit {
  protected readonly store = inject(LabelsStore);

  ngOnInit(): void {
    void this.store.load();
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
