import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { LabelPalette } from '../labels/label-palette';
import { SuggestionSort } from '../api/types';
import { IndexStore } from '../index/index.store';
import { KeyComponent } from '../key/key.component';
import { bpmDifference, keyRelation, matchSummary } from './matching';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmComponent } from '../bpm/bpm.component';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';
import { TrackOptionsComponent } from './track-options.component';

/**
 * Mode Suggestions: the matches of the selected track, one row each, newest found first. On top the multi-select label filter,
 * then one line that says how many matches are left and how they were chosen, with the sort choice.
 * A click on a match makes it the candidate without playing it; its play button plays it and makes it the candidate too.
 * While none of her tracks has a key and BPM (`IndexStore.noKeyOrBpm`) nothing can match: for a selected track a notice
 * says so instead, and `SetStore` asks for no suggestions. Before a selection nothing shows here, as always. The matches
 * scroll under the filters and that line.
 */
@Component({
  selector: 'app-suggestions',
  imports: [BpmComponent, KeyComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (index.noKeyOrBpm() && store.selectedItem() !== null) {
      <p class="card notice" role="note">
        <!-- The space leads the span's text: Angular drops a text node of spaces only, between the two elements. -->
        <strong>Suggestions by key and BPM are coming.</strong><span class="muted"> Your tracks have no key and BPM yet; the next update adds them. Until then, Playlists shows every earlier set this track was in.</span>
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
              @if (result.reason === 'no_key_or_bpm' || result.bpm === null || selected.key === null || selected.bpm === null) {
                No key or BPM known for this track, so no suggestions.
              } @else {
                {{ summary(result.suggestions.length, result.bpm) }}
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
      @if (answer && answer.suggestions.length > 0 && selected.key !== null && selected.bpm !== null) {
        <ul class="track-list scroll" role="list" aria-label="Suggestions">
          @for (suggestion of answer.suggestions; track suggestion.reference) {
            @let isCandidate = suggestion.reference === store.candidate()?.reference;
            <li class="track-row" [class.candidate]="isCandidate">
              <app-play-button [track]="suggestion" (played)="store.setCandidate(suggestion)" />
              <button type="button" class="choose" [attr.aria-pressed]="isCandidate" (click)="store.setCandidate(suggestion)">
                <span class="name"><span class="title" [title]="suggestion.title">{{ suggestion.title }}</span> <span class="artists muted" [title]="suggestion.artists.join(', ')">{{ suggestion.artists.join(', ') }}</span></span>
                <app-label-chips [labels]="suggestion.labels" />
              </button>
              <span class="value key"><span class="visually-hidden">Key</span> <app-key [code]="suggestion.key" /> <small>{{ relation(selected.key, suggestion.key) }}</small></span>
              <span class="value bpm"><span class="visually-hidden">BPM</span> <app-bpm [bpm]="suggestion.bpm" [factor]="suggestion.bpmFactor" /> <small>{{ difference(selected.bpm, suggestion.bpm) }}</small></span>
              <span class="value found">
                <span class="visually-hidden">Found</span> <span>{{ suggestion.foundYear ?? '–' }}</span>
                @if (suggestion.releaseYear !== null) {
                  <small><span class="visually-hidden">Released</span><span aria-hidden="true">rel.</span> {{ suggestion.releaseYear }}</small>
                }
              </span>
              <app-track-options [track]="suggestion" />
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
    /* Two rows of labels and the edge of a third, so she sees that there are more; the padding keeps the focus ring whole. */
    .filters { display: flex; flex-wrap: wrap; gap: 6px; max-height: 96px; margin: -4px; padding: 4px; overflow-y: auto; }
    .filter { font: inherit; font-size: var(--text-md); font-weight: 600; min-height: 36px; padding: 0 var(--space-3); border-radius: var(--radius-pill); border: 1px solid var(--border-control); background: transparent; color: var(--text); cursor: pointer; }
    .filter:hover { background: var(--surface-hover); }
    .filter[aria-pressed='true'] { background: var(--accent); border-color: var(--accent); color: var(--on-accent); }
    .meta { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
    .meta select { flex: none; min-height: var(--touch); padding: 0 var(--space-1); font-size: var(--text-md); font-weight: 600; background: var(--surface); border-color: transparent; }
    /* Takes the height that is left; when that is less than some three rows, the column scrolls (SetPageComponent). */
    .track-list { flex: 1 1 0; min-height: 180px; overflow-y: auto; }
    .track-row { display: grid; grid-template-columns: auto minmax(0, 1fr) 50px 36px 58px auto; gap: 6px; align-items: center; }
    .choose { display: flex; align-items: center; gap: var(--space-2); --chips-width: 45%; min-width: 0; min-height: var(--touch-large); padding: var(--space-1); border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    .name { flex: 1; min-width: 0; }
    .value { display: flex; flex-direction: column; align-items: flex-end; gap: 1px; line-height: 1.3; }
    .key { align-items: center; font-size: var(--text-md); }
    small { font-size: var(--text-sm); color: var(--text-muted); }
    .track-row app-key { line-height: 1; }
    .track-row:hover app-track-options, .track-row:has(:focus-visible) app-track-options { opacity: 1; }
    /* A narrow column keeps its width for the title: the labels go under it. */
    @container (max-width: 480px) {
      .track-row { grid-template-columns: auto minmax(0, 1fr) 46px 36px 56px auto; }
      app-track-options { --icon-width: 28px; }
      .choose { --chips-width: 100%; flex-direction: column; align-items: stretch; justify-content: center; gap: 3px; }
      .name { flex: none; }
    }
    /* Stacked, the page scrolls, not the list. */
    @media (max-width: 999.98px) { .track-list { flex: none; min-height: 0; } }
  `,
})
export class SuggestionsComponent {
  protected readonly store = inject(SetStore);
  protected readonly index = inject(IndexStore);
  protected readonly palette = inject(LabelPalette);
  protected readonly sorts: readonly { readonly value: SuggestionSort; readonly label: string }[] = [
    { value: 'found', label: 'Newest found' },
    { value: 'release', label: 'Newest release' },
    { value: 'bpm', label: 'Closest BPM' },
  ];
  protected readonly summary = matchSummary;
  protected readonly relation = keyRelation;
  protected readonly difference = bpmDifference;

  protected chooseSort(event: Event): void {
    const chosen = this.sorts.find((sort) => sort.value === (event.target as HTMLSelectElement).value);
    if (chosen !== undefined) {
      void this.store.setSort(chosen.value);
    }
  }
}
