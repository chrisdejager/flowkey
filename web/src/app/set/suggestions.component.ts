import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, output } from '@angular/core';
import { LabelPalette } from '../labels/label-palette';
import { SuggestionSort } from '../api/types';
import { IndexStore } from '../index/index.store';
import { KeyComponent } from '../key/key.component';
import { MatchRowComponent } from './match-row.component';
import { matchSummary } from './matching';
import { SetStore } from './set.store';

/**
 * Mode Suggestions: the matches of the selected track, one row each, newest added first. On top the multi-select filters,
 * the labels and the keys that match, then one line that says how many matches are left and how they were chosen, with the sort choice.
 * A click on a match makes it the candidate without playing it; its play button plays it and makes it the candidate too.
 * While none of the DJ's tracks has a key and BPM (`IndexStore.noKeyOrBpm`) nothing can match: for a selected track a
 * notice says so instead, and `SetStore` asks for no suggestions. So does one for a selected track without a key or BPM:
 * not looked up yet, or not found. Before a selection nothing shows here, as always. The
 * matches scroll under the filters and that line.
 */
@Component({
  selector: 'app-suggestions',
  imports: [DecimalPipe, KeyComponent, MatchRowComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (index.noKeyOrBpm() && store.selectedItem() !== null) {
      <p class="card notice" role="note">
        <!-- The space leads the span's text: Angular drops a text node of spaces only, between the two elements. -->
        @if (index.lookingUp()) {
          <strong>Key and BPM are being looked up.</strong><span class="muted"> None of your tracks has them yet; suggestions show as they come in, the tracks you added last first. Until then, Playlists shows every earlier set this track was in.</span>
        } @else {
          <strong>Your tracks have no key and BPM yet.</strong><span class="muted"> Suggestions need them. Playlists shows every earlier set this track was in.</span>
        }
      </p>
    } @else if (unmatched(); as status) {
      <p class="card notice" role="note">
        @if (status === 'pending') {
          <strong>This track has no key and BPM yet.</strong><span class="muted"> It has not been looked up; suggestions show once it has them. Until then, Playlists shows every earlier set it was in.</span>
        } @else {
          <strong>No key and BPM found for this track.</strong><span class="muted"> So it gets no suggestions. Playlists shows every earlier set it was in.</span>
        }
      </p>
    } @else if (store.selectedItem(); as selected) {
      <div class="controls">
        @if (palette.labels().length > 0) {
          <div class="filters" role="group" aria-label="Filter by label">
            @for (label of palette.labels(); track label.id) {
              <button type="button" class="filter" [attr.aria-pressed]="store.labelFilter().includes(label.id)" (click)="store.toggleLabel(label.id)">
                {{ label.name }}
              </button>
            }
          </div>
        }
        <!-- There while the matches load too, so the list does not jump. -->
        <div class="keys" role="group" aria-label="Filter by key">
          @for (key of store.suggestions()?.keys; track key) {
            <button type="button" class="filter key" [attr.aria-pressed]="store.keyFilter().includes(key)" (click)="store.toggleKey(key)">
              <app-key [code]="key" />
            </button>
          }
        </div>
        <div class="meta">
          @if (store.suggestionsError(); as failure) {
            <p class="alert" role="alert">
              Could not load the suggestions.
              @if (failure.requestId; as requestId) {
                Request id: {{ requestId }}
              }
            </p>
          } @else if (store.suggestions(); as result) {
            <p class="summary muted sub">
              @if (result.bpm === null) {
                No key or BPM known for this track, so no suggestions.
              } @else {
                {{ summary(result.suggestions.length, result.bpm) }}
                @let status = index.status();
                @if (status && index.lookingUp()) {
                  <br>From the {{ status.withKeyAndBpm | number }} of {{ status.tracks | number }} tracks with key and BPM so far.
                }
              }
            </p>
          } @else {
            <p class="summary muted sub">Loading the suggestions…</p>
          }
          <select aria-label="Sort" (change)="chooseSort($event)">
            @for (option of sorts; track option.value) {
              <option [value]="option.value" [selected]="option.value === store.sort()">{{ option.label }}</option>
            }
          </select>
        </div>
      </div>
      @let answer = store.suggestionsError() === null ? store.suggestions() : null;
      @if (answer && answer.suggestions.length > 0) {
        <p class="column-head muted" aria-hidden="true">Released</p>
        <ul class="track-list scroll" role="list" aria-label="Suggestions">
          @for (suggestion of answer.suggestions; track suggestion.reference) {
            @let isCandidate = suggestion.reference === store.candidate()?.reference;
            <li class="track-row" [class.candidate]="isCandidate">
              <app-match-row [track]="suggestion" [candidate]="isCandidate"
                (picked)="store.setCandidate(suggestion); picked.emit()" (played)="store.setCandidate(suggestion)" />
            </li>
          }
        </ul>
      }
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; container-type: inline-size; }
    :host > * { flex: none; }
    .notice { margin: var(--space-3) var(--space-4); padding: var(--space-4); line-height: 1.5; background: var(--surface-raised); }
    .controls { display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-3) var(--space-4) var(--space-2); border-bottom: 1px solid var(--border); }
    /* Two rows of labels and the edge of a third, so the DJ sees that there are more; the padding keeps the focus ring whole. */
    .filters { display: flex; flex-wrap: wrap; gap: 6px; max-height: 96px; margin: -4px; padding: 4px; overflow-y: auto; }
    .filter { font: inherit; font-size: var(--text-md); font-weight: 600; min-height: 36px; padding: 0 var(--space-3); border-radius: var(--radius-pill); border: 1px solid var(--border-control); background: transparent; color: var(--text); cursor: pointer; }
    .filter:hover { background: var(--surface-hover); }
    .filter[aria-pressed='true'] { background: var(--accent); border-color: var(--accent); color: var(--on-accent); }
    .keys { display: flex; flex-wrap: wrap; gap: 6px; min-height: 36px; }
    .key { padding: 0 5px; }
    /* A key keeps its own colour, so a chosen one has the look of a selected row. */
    .filter.key[aria-pressed='true'] { background: var(--accent-bg); border-color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); color: var(--text); }
    .meta { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
    .meta select { flex: none; min-height: var(--touch); padding: 0 var(--space-1); font-size: var(--text-md); font-weight: 600; background: var(--surface); border-color: transparent; }
    /* Takes the height that is left; when that is less than some three rows, the column scrolls (SetPageComponent). */
    .track-list { flex: 1 1 0; min-height: 180px; overflow-y: auto; }
    /* On a phone the column scrolls as a whole (SetPageComponent). */
    @media (max-width: 559.98px), (max-width: 999.98px) and (max-height: 599.98px) { .track-list { flex: none; min-height: 0; } }
    @media (pointer: coarse) { .filter, .keys { min-height: var(--touch); } .filters { max-height: 104px; } .meta select { font-size: 16px; } }
  `,
})
export class SuggestionsComponent {
  protected readonly store = inject(SetStore);
  protected readonly index = inject(IndexStore);
  protected readonly palette = inject(LabelPalette);
  protected readonly sorts: readonly { readonly value: SuggestionSort; readonly label: string }[] = [
    { value: 'found', label: 'Newest added' },
    { value: 'release', label: 'Newest release' },
    { value: 'bpm', label: 'Closest BPM' },
  ];
  /** The DJ clicked a match, which is the candidate now. */
  readonly picked = output();
  protected readonly summary = matchSummary;
  /** Why the selected track has no suggestions, when it lacks a key or BPM; null when it has both, or nothing is selected. */
  protected readonly unmatched = computed(() => {
    const item = this.store.selectedItem();
    return item === null || (item.key !== null && item.bpm !== null) ? null : item.keyBpmStatus;
  });

  protected chooseSort(event: Event): void {
    const chosen = this.sorts.find((sort) => sort.value === (event.target as HTMLSelectElement).value);
    if (chosen !== undefined) {
      void this.store.setSort(chosen.value);
    }
  }
}
