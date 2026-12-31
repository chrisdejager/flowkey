import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { LabelPalette } from '../labels/label-palette';
import { SuggestionSort } from '../api/types';
import { IndexStore } from '../index/index.store';
import { bpmDifference, keyRelation } from './matching';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmComponent } from '../bpm/bpm.component';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';
import { TrackOptionsComponent } from './track-options.component';

/**
 * Mode Suggestions: the matches of the selected track, with the multi-select label filter and the sort choice on top.
 * A click on a match makes it the candidate without playing it; its play button plays it and makes it the candidate too.
 * While none of her tracks has a key and BPM (`IndexStore.noKeyOrBpm`) nothing can match: for a selected track a notice
 * says so instead, and `SetStore` asks for no suggestions. Before a selection the column stays empty, as always. The
 * matches scroll under the filters and the column headers.
 */
@Component({
  selector: 'app-suggestions',
  imports: [BpmComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (index.noKeyOrBpm() && store.selectedItem() !== null) {
      <p class="card notice" role="note">
        <!-- The space leads the span's text: Angular drops a text node of spaces only, between the two elements. -->
        <strong>Suggestions by key and BPM are coming.</strong><span class="muted"> Your tracks have no key and BPM yet; the next update adds them. Until then, Playlists shows every earlier set this track was in.</span>
      </p>
    } @else if (store.selectedItem(); as selected) {
      <div class="controls">
        <div class="filters" role="group" aria-label="Filter by label">
          @for (label of palette.labels(); track label.id) {
            <button type="button" class="filter" [attr.aria-pressed]="store.labelFilter().includes(label.id)" (click)="store.toggleLabel(label.id)">
              {{ label.name }}
            </button>
          }
        </div>
        <label class="sort muted">
          Sort
          <select (change)="chooseSort($event)">
            @for (option of sorts; track option.value) {
              <option [value]="option.value" [selected]="option.value === store.sort()">{{ option.label }}</option>
            }
          </select>
        </label>
      </div>
      <section class="card">
      @if (store.suggestionsError(); as failure) {
        <p class="alert pad" role="alert">
          Could not load the suggestions.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      } @else if (store.suggestions(); as result) {
        @if (result.reason === 'no_key_or_bpm' || result.bpm === null || selected.key === null || selected.bpm === null) {
          <p class="summary muted pad">No key or BPM known for this track, so no suggestions.</p>
        } @else {
          <p class="summary muted pad">
            Key {{ result.keys.join(' · ') }} — BPM {{ round(result.bpm.low) }}–{{ round(result.bpm.high) }} —
            {{ result.suggestions.length }} {{ result.suggestions.length === 1 ? 'match' : 'matches' }}
          </p>
          @if (result.suggestions.length > 0) {
            <div class="scroll"><table>
              <thead>
                <tr><th scope="col"><span class="visually-hidden">Play</span></th><th scope="col">Track</th><th scope="col">Key</th><th scope="col">BPM</th><th scope="col">Found</th><th scope="col">Released</th><th scope="col" class="more"><span class="visually-hidden">More options</span></th></tr>
              </thead>
              <tbody>
                @for (suggestion of result.suggestions; track suggestion.reference) {
                  @let isCandidate = suggestion.reference === store.candidate()?.reference;
                  <tr [class.candidate]="isCandidate">
                    <td class="play"><app-play-button [track]="suggestion" (played)="store.setCandidate(suggestion)" /></td>
                    <td>
                      <button type="button" [attr.aria-pressed]="isCandidate" (click)="store.setCandidate(suggestion)">
                        <span class="name"><span class="title">{{ suggestion.title }}</span> <span class="artists muted">{{ suggestion.artists.join(', ') }}</span></span>
                        <app-label-chips [labels]="suggestion.labels" />
                      </button>
                    </td>
                    <td>{{ suggestion.key }} <span class="relation muted">{{ relation(selected.key, suggestion.key) }}</span></td>
                    <td><app-bpm [bpm]="suggestion.bpm" [factor]="suggestion.bpmFactor" /> <span class="relation muted">{{ difference(selected.bpm, suggestion.bpm) }}</span></td>
                    <td>{{ suggestion.foundYear ?? '–' }}</td>
                    <td>{{ suggestion.releaseYear ?? '–' }}</td>
                    <td class="more"><app-track-options [track]="suggestion" /></td>
                  </tr>
                }
              </tbody>
            </table></div>
          }
        }
      } @else {
        <p class="summary muted pad">Loading the suggestions…</p>
      }
      </section>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; gap: var(--space-3); }
    :host > * { flex: none; }
    section.card { flex: 0 1 auto; min-height: 0; display: flex; flex-direction: column; }
    section.card > .pad { flex: none; }
    .scroll { min-height: 0; overflow-y: auto; }
    thead { position: sticky; top: 0; z-index: 1; background: var(--surface); }
    .controls { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-3); }
    .filters { display: flex; flex-wrap: wrap; gap: var(--space-2); }
    .filter { font: inherit; font-size: var(--text-md); min-height: 36px; padding: 0 14px; border-radius: var(--radius-pill); border: 1px solid var(--border-control); background: transparent; color: var(--text-muted); cursor: pointer; }
    .filter:hover { background: var(--surface-hover); }
    .filter[aria-pressed='true'] { background: var(--accent-bg); border-color: var(--accent); color: var(--accent); }
    .sort { display: flex; align-items: center; gap: var(--space-2); font-size: var(--text-md); }
    .sort select { min-height: 36px; font-size: var(--text-md); }
    .notice { margin: 0; padding: 18px; line-height: 1.5; }
    .pad { padding: var(--space-4) 18px; }
    .summary { font-size: var(--text-md); }
    .relation { font-size: var(--text-sm); margin-left: 4px; }
    .artists { font-size: var(--text-sm); display: block; }
    .name { min-width: 0; }
    table { width: 100%; min-width: 560px; border-collapse: collapse; }
    th { text-align: left; padding: 8px 8px 8px 0; color: var(--text-muted); font-weight: 500; font-size: var(--text-sm); border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); }
    th:first-child { width: 52px; }
    td { padding: 0 8px 0 0; height: 56px; border-bottom: 1px solid var(--border-row); }
    td.play { padding: 0 0 0 16px; }
    td:nth-child(2) { padding: 0; }
    tr:last-child td { border-bottom: 0; }
    .title { font-size: var(--text-base); font-weight: 500; display: block; }
    td:nth-child(2) button { display: flex; align-items: center; justify-content: space-between; gap: 12px; width: 100%; min-height: 56px; padding: 6px 16px; border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    tbody tr:hover { background: var(--surface-hover); }
    .more { width: 44px; }
    tr:hover app-track-options, tr:has(:focus-visible) app-track-options { visibility: visible; }
    tr.candidate { background: var(--surface-hover); box-shadow: inset 3px 0 0 var(--candidate); }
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
  protected readonly round = Math.round;
  protected readonly relation = keyRelation;
  protected readonly difference = bpmDifference;

  protected chooseSort(event: Event): void {
    const chosen = this.sorts.find((sort) => sort.value === (event.target as HTMLSelectElement).value);
    if (chosen !== undefined) {
      void this.store.setSort(chosen.value);
    }
  }
}
