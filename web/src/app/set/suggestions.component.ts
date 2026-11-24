import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { bpmDifference, keyRelation } from './matching';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';

/**
 * Mode Suggestions: the matches of the selected track, newest found first (label filter and sort: slice 6). A click on
 * a match makes it the candidate without playing it (play buttons: slice 8).
 */
@Component({
  selector: 'app-suggestions',
  imports: [LabelChipsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.selectedItem(); as selected) {
      @if (store.suggestionsError(); as failure) {
        <p role="alert">
          Could not load the suggestions.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      } @else if (store.suggestions(); as result) {
        @if (result.reason === 'no_key_or_bpm' || result.bpm === null || selected.key === null || selected.bpm === null) {
          <p class="summary">No key or BPM known for this track, so no suggestions.</p>
        } @else {
          <p class="summary">
            Key {{ result.keys.join(' · ') }} — BPM {{ round(result.bpm.low) }}–{{ round(result.bpm.high) }} —
            {{ result.suggestions.length }} {{ result.suggestions.length === 1 ? 'match' : 'matches' }}
          </p>
          @if (result.suggestions.length > 0) {
            <table>
              <thead>
                <tr><th scope="col">Track</th><th scope="col">Key</th><th scope="col">BPM</th><th scope="col">Found</th><th scope="col">Released</th></tr>
              </thead>
              <tbody>
                @for (suggestion of result.suggestions; track suggestion.reference) {
                  @let isCandidate = suggestion.reference === store.candidate()?.reference;
                  <tr [class.candidate]="isCandidate">
                    <td>
                      <button type="button" [attr.aria-pressed]="isCandidate" (click)="store.setCandidate(suggestion)">
                        <span class="title">{{ suggestion.title }}</span> <span class="artists">{{ suggestion.artists.join(', ') }}</span>
                        <app-label-chips [labels]="suggestion.labels" />
                      </button>
                    </td>
                    <td>{{ suggestion.key }} <span class="relation">{{ relation(selected.key, suggestion.key) }}</span></td>
                    <td>{{ round(suggestion.bpm) }} <span class="relation">{{ difference(selected.bpm, suggestion.bpm) }}</span></td>
                    <td>{{ suggestion.foundYear ?? '–' }}</td>
                    <td>{{ suggestion.releaseYear ?? '–' }}</td>
                  </tr>
                }
              </tbody>
            </table>
          }
        }
      } @else {
        <p class="summary">Loading the suggestions…</p>
      }
    }
  `,
  styles: `
    .summary, .artists, .relation { color: #666; }
    .relation { font-size: 0.85em; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; color: #666; font-weight: normal; font-size: 0.85em; border-bottom: 1px solid #ddd; }
    td { padding: 0.4rem 0.5rem 0.4rem 0; border-bottom: 1px solid #eee; font-variant-numeric: tabular-nums; }
    .title { font-weight: 500; display: block; }
    button { padding: 0; border: 0; background: none; font: inherit; text-align: left; cursor: pointer; width: 100%; }
    tr.candidate { background: #fff7ec; box-shadow: inset 3px 0 0 #e0912b; }
  `,
})
export class SuggestionsComponent {
  protected readonly store = inject(SetStore);
  protected readonly round = Math.round;
  protected readonly relation = keyRelation;
  protected readonly difference = bpmDifference;
}
