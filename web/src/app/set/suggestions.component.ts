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
                <tr><th scope="col">Track</th><th scope="col">Key</th><th scope="col">BPM</th><th scope="col">Found</th><th scope="col">Released</th></tr>
              </thead>
              <tbody>
                @for (suggestion of result.suggestions; track suggestion.reference) {
                  @let isCandidate = suggestion.reference === store.candidate()?.reference;
                  <tr [class.candidate]="isCandidate">
                    <td>
                      <button type="button" [attr.aria-pressed]="isCandidate" (click)="store.setCandidate(suggestion)">
                        <span class="title">{{ suggestion.title }}</span> <span class="artists muted">{{ suggestion.artists.join(', ') }}</span>
                        <app-label-chips [labels]="suggestion.labels" />
                      </button>
                    </td>
                    <td>{{ suggestion.key }} <span class="relation muted">{{ relation(selected.key, suggestion.key) }}</span></td>
                    <td>{{ round(suggestion.bpm) }} <span class="relation muted">{{ difference(selected.bpm, suggestion.bpm) }}</span></td>
                    <td>{{ suggestion.foundYear ?? '–' }}</td>
                    <td>{{ suggestion.releaseYear ?? '–' }}</td>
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
    :host { display: block; }
    .pad { padding: var(--space-4) 18px; }
    .summary { font-size: var(--text-md); }
    .relation { font-size: var(--text-sm); margin-left: 4px; }
    .artists { font-size: var(--text-sm); }
    table { width: 100%; min-width: 560px; border-collapse: collapse; }
    th { text-align: left; padding: 8px 8px 8px 0; color: var(--text-muted); font-weight: 500; font-size: var(--text-sm); border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); }
    th:first-child { padding-left: 16px; }
    td { padding: 0 8px 0 0; height: 56px; border-bottom: 1px solid var(--border-row); }
    td:first-child { padding: 0; }
    tr:last-child td { border-bottom: 0; }
    .title { font-size: var(--text-base); font-weight: 500; display: block; }
    button { display: block; width: 100%; min-height: 56px; padding: 6px 16px; border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    tbody tr:hover { background: var(--surface-hover); }
    tr.candidate { background: var(--surface-hover); box-shadow: inset 3px 0 0 var(--candidate); }
  `,
})
export class SuggestionsComponent {
  protected readonly store = inject(SetStore);
  protected readonly round = Math.round;
  protected readonly relation = keyRelation;
  protected readonly difference = bpmDifference;
}
