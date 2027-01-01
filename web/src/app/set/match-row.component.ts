import { ChangeDetectionStrategy, Component, input, output } from '@angular/core';
import { FoundTrack } from '../api/types';
import { KeyComponent } from '../key/key.component';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmMenuComponent } from './bpm-menu.component';
import { LabelChipsComponent } from './label-chips.component';
import { releasedInFull, releasedText } from './release-date';

/**
 * What a row shows of a track the DJ may insert, in Suggestions and in Search: play, title and artists with the labels (one
 * button, which picks the track), key, BPM (a button, which corrects it) and when it was released, under
 * the list's `.column-head`. The list has the `<li class="track-row">` around it, and stands in a container (`container-type: inline-size`): a narrow one puts the labels under the title.
 */
@Component({
  selector: 'app-match-row',
  imports: [BpmMenuComponent, KeyComponent, LabelChipsComponent, PlayButtonComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let shown = track();
    <app-play-button [track]="shown" (played)="played.emit()" />
    <button type="button" class="choose" [attr.aria-pressed]="candidate()" (click)="picked.emit()">
      <span class="name"><span class="title" [title]="shown.title">{{ shown.title }}</span> <span class="artists muted" [title]="shown.artists.join(', ')">{{ shown.artists.join(', ') }}</span></span>
      <app-label-chips [labels]="shown.labels" />
    </button>
    <span class="value key"><span class="visually-hidden">Key</span> <app-key [code]="shown.key" /></span>
    <span class="value bpm"><span class="visually-hidden">BPM</span> <app-bpm-menu [track]="shown" /></span>
    <span class="value released" [class.in-set]="inSet()">
      @if (inSet()) {
        <small>in set</small>
      } @else {
        <span class="visually-hidden">Released</span>
        @if (shown.released; as released) {
          <span [title]="inFull(released)">{{ text(released) }}</span>
        } @else {
          <span>–</span>
        }
      }
    </span>
  `,
  styles: `
    :host { display: grid; grid-template-columns: auto minmax(0, 1fr) 50px 44px 66px; gap: 6px; align-items: center; }
    .choose { display: flex; align-items: center; gap: var(--space-2); --chips-width: 45%; min-width: 0; min-height: var(--touch-large); padding: var(--space-1); border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    .name { flex: 1; min-width: 0; }
    .value { display: flex; flex-direction: column; align-items: flex-end; gap: 1px; line-height: 1.3; }
    .released { white-space: nowrap; }
    .key { align-items: center; font-size: var(--text-md); }
    small { font-size: var(--text-sm); color: var(--text-muted); }
    app-key { line-height: 1; }
    /* A narrow column keeps its width for the title: the labels go under it. */
    @container (max-width: 480px) {
      :host { grid-template-columns: auto minmax(0, 1fr) 46px 44px 66px; }
      .choose { --chips-width: 100%; flex-direction: column; align-items: stretch; justify-content: center; gap: 3px; }
      .name { flex: none; }
      /* On a phone the BPM goes under the key, at the edge, and the release date is left out. */
      @media (pointer: coarse) {
        :host { --bpm-height: 28px; grid-template-columns: auto minmax(0, 1fr) auto; gap: 0 6px; }
        app-play-button { grid-area: 1 / 1 / 3 / auto; }
        .choose { grid-area: 1 / 2 / 3; }
        .key { grid-area: 1 / 3; align-self: end; align-items: flex-end; padding-right: var(--space-2); }
        .bpm { grid-area: 2 / 3; align-self: start; padding-right: var(--space-1); }
        .released:not(.in-set) { display: none; }
        .released { grid-area: 3 / 2; align-items: flex-start; padding-left: var(--space-1); }
      }
    }
  `,
})
export class MatchRowComponent {
  protected readonly text = (released: string): string => releasedText(released);
  protected readonly inFull = releasedInFull;
  readonly track = input.required<Omit<FoundTrack, 'inPlaylist'>>();
  readonly candidate = input.required<boolean>();
  /** The source playlist holds it already: says so in place of the release date. */
  readonly inSet = input(false);
  /** The DJ clicked the track. */
  readonly picked = output();
  /** The DJ pressed its play button, which plays it. */
  readonly played = output();
}
