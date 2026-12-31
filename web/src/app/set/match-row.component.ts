import { ChangeDetectionStrategy, Component, input, output } from '@angular/core';
import { FoundTrack } from '../api/types';
import { BpmComponent } from '../bpm/bpm.component';
import { KeyComponent } from '../key/key.component';
import { PlayButtonComponent } from '../player/play-button.component';
import { LabelChipsComponent } from './label-chips.component';
import { TrackOptionsComponent } from './track-options.component';

/**
 * What a row shows of a track the DJ may insert, in Suggestions and in Search: play, title and artists with the labels (one
 * button, which picks the track), key, BPM, the year the DJ found it and ⋯. The list has the `<li class="track-row">`
 * around it, and stands in a container (`container-type: inline-size`): a narrow one puts the labels under the title.
 */
@Component({
  selector: 'app-match-row',
  imports: [BpmComponent, KeyComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let shown = track();
    <app-play-button [track]="shown" (played)="played.emit()" />
    <button type="button" class="choose" [attr.aria-pressed]="candidate()" (click)="picked.emit()">
      <span class="name"><span class="title" [title]="shown.title">{{ shown.title }}</span> <span class="artists muted" [title]="shown.artists.join(', ')">{{ shown.artists.join(', ') }}</span></span>
      <app-label-chips [labels]="shown.labels" />
    </button>
    <span class="value key"><span class="visually-hidden">Key</span> <app-key [code]="shown.key" /> @if (keyNote(); as note) {<small>{{ note }}</small>}</span>
    <span class="value bpm"><span class="visually-hidden">BPM</span> <app-bpm [bpm]="shown.bpm" [factor]="shown.bpmFactor" /> @if (bpmNote(); as note) {<small>{{ note }}</small>}</span>
    <span class="value found">
      @if (inSet()) {
        <small>in set</small>
      } @else {
        <span class="visually-hidden">Found</span> <span>{{ shown.foundYear ?? '–' }}</span>
        @if (shown.releaseYear !== null) {
          <small><span class="visually-hidden">Released</span><span aria-hidden="true">rel.</span> {{ shown.releaseYear }}</small>
        }
      }
    </span>
    <app-track-options [track]="shown" />
  `,
  styles: `
    :host { display: grid; grid-template-columns: auto minmax(0, 1fr) 50px 36px 58px auto; gap: 6px; align-items: center; }
    .choose { display: flex; align-items: center; gap: var(--space-2); --chips-width: 45%; min-width: 0; min-height: var(--touch-large); padding: var(--space-1); border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    .name { flex: 1; min-width: 0; }
    .value { display: flex; flex-direction: column; align-items: flex-end; gap: 1px; line-height: 1.3; }
    .key { align-items: center; font-size: var(--text-md); }
    small { font-size: var(--text-sm); color: var(--text-muted); }
    app-key { line-height: 1; }
    /* Without a BPM there is no ⋯; its place stays, so the values of every row are in line. */
    app-track-options { min-width: var(--icon-width, var(--touch)); }
    :host(:hover) app-track-options, :host(:has(:focus-visible)) app-track-options { opacity: 1; }
    /* A narrow column keeps its width for the title: the labels go under it. */
    @container (max-width: 480px) {
      :host { grid-template-columns: auto minmax(0, 1fr) 46px 36px 56px auto; }
      app-track-options { --icon-width: 28px; }
      .choose { --chips-width: 100%; flex-direction: column; align-items: stretch; justify-content: center; gap: 3px; }
      .name { flex: none; }
      /* For a finger ⋯ is as wide as it is high; the BPM goes under the key and the years under the artists for that. */
      @media (pointer: coarse) {
        :host { grid-template-columns: auto minmax(0, 1fr) auto auto; gap: 2px 6px; }
        app-track-options { --icon-width: var(--touch); grid-area: 1 / 4 / 3 / auto; }
        app-play-button { grid-area: 1 / 1 / 3 / auto; }
        .choose { grid-area: 1 / 2; min-height: 0; padding-bottom: 0; }
        .value { flex-direction: row; align-items: baseline; justify-content: flex-end; gap: var(--space-1); }
        .key { grid-area: 1 / 3; }
        .bpm { grid-area: 2 / 3; }
        .found { grid-area: 2 / 2; justify-content: flex-start; padding-left: var(--space-1); font-size: var(--text-sm); color: var(--text-muted); }
      }
    }
  `,
})
export class MatchRowComponent {
  readonly track = input.required<Omit<FoundTrack, 'inPlaylist'>>();
  readonly candidate = input.required<boolean>();
  /** How its key and BPM relate to the selected track's, small under them. */
  readonly keyNote = input<string>();
  readonly bpmNote = input<string>();
  /** The source playlist holds it already: says so in place of the years. */
  readonly inSet = input(false);
  /** The DJ clicked the track. */
  readonly picked = output();
  /** The DJ pressed its play button, which plays it. */
  readonly played = output();
}
