import { ChangeDetectionStrategy, Component, OnInit, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Label } from '../api/types';
import { LinkPlaylistsComponent } from './link-playlists.component';
import { labelChipClass } from './label-colour';
import { CommandFailure, LabelsStore } from './labels.store';

/**
 * Route /labels: the DJ's labels with the playlists that feed them. A track has a label when it is in one of its
 * playlists, so a rhythm kept in one playlist per year is one label with several playlists (US2). Opened from a set
 * screen (?from=<playlistId>) it offers Back to that playlist.
 */
@Component({
  selector: 'app-labels-page',
  imports: [RouterLink, LinkPlaylistsComponent],
  providers: [LabelsStore],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (from(); as playlistId) {
      <nav class="back" aria-label="Back"><a class="btn ghost" [routerLink]="['/set', playlistId]">Back</a></nav>
    }
    <h1>Labels</h1>
    @if (store.failure(); as failure) {
      <p class="alert" role="alert">
        Could not load your labels.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (store.labels(); as labels) {
      <p class="note">A track gets a label when it is in one of the label's playlists. Link this year's playlist next to last year's.</p>
      <section class="card">
      @if (store.error(); as failure) {
        <p class="alert" role="alert">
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
            <app-link-playlists [labelName]="label.name" [linkedIds]="linkedIds(label)" [busy]="store.busy()"
              (link)="store.linkMany(label.id, $event)" />
          </li>
        } @empty {
          <li class="none muted">No labels yet. Create the first one below.</li>
        }
      </ul>
      <form (submit)="create($event, name)">
        <input #name type="text" maxlength="40" placeholder="New label, e.g. Flowing" aria-label="Name of the new label" [disabled]="store.busy()" />
        <button type="submit" class="btn primary" [disabled]="store.busy()">Create label</button>
      </form>
      </section>
    } @else {
      <p class="muted">Loading your labels…</p>
    }
  `,
  styles: `
    :host { display: block; padding-bottom: var(--space-5); }
    .back { margin-bottom: var(--space-2); }
    .back .btn { margin-left: calc(-1 * var(--space-2)); padding: 0 var(--space-2); }
    h1 + * { margin-top: var(--space-1); }
    .note { margin-bottom: 14px; }
    ul { list-style: none; margin: 0; padding: 0; }
    .card > .alert { padding: var(--space-3) 18px; border-bottom: 1px solid var(--border); }
    .labels > li { display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: var(--space-3) var(--space-4); align-items: start; padding: var(--space-4) 18px; border-bottom: 1px solid var(--border-row); }
    .labels > li.none { display: block; }
    h2 { display: flex; align-items: center; min-height: var(--touch); }
    .name { font-size: var(--text-md); padding: 4px 12px; }
    .linked { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; min-height: var(--touch); }
    .linked > li { display: inline-flex; align-items: center; gap: 4px; font-size: var(--text-md); background: var(--surface-raised); border-radius: var(--radius-control); padding: 0 0 0 var(--space-3); min-height: var(--touch); }
    .linked > li.none { background: none; padding: 0; }
    .x { font: inherit; width: var(--touch); height: var(--touch); border: 0; background: transparent; color: var(--text-muted); cursor: pointer; }
    .x:hover:not(:disabled) { color: var(--danger); }
    form { display: flex; flex-wrap: wrap; gap: 10px; padding: var(--space-4) 18px; }
    input { flex: 1 1 220px; min-width: 0; }
    form .btn { min-height: var(--touch-large); }
    @media (max-width: 999.98px) { :host > :first-child { min-height: var(--touch); padding: 0 0 0 var(--menu-room); display: flex; align-items: center; } }
    @media (max-width: 560px) {
      .labels > li { grid-template-columns: 1fr; }
      h2 { min-height: 0; }
    }
  `,
})
export class LabelsPageComponent implements OnInit {
  protected readonly store = inject(LabelsStore);
  /** Query param ?from=<playlistId> (withComponentInputBinding): opened from that playlist's set screen, so Back leads there. */
  readonly from = input<string>();

  ngOnInit(): void {
    void this.store.load();
  }

  protected chipClass(order: number): string {
    return labelChipClass(order);
  }

  protected linkedIds(label: Label): ReadonlySet<string> {
    return new Set(label.playlists.map((playlist) => playlist.id));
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
