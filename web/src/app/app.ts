import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { IndexStore } from './index/index.store';
import { PlayerBarComponent } from './player/player-bar.component';

@Component({
  imports: [DecimalPipe, RouterLink, RouterOutlet, PlayerBarComponent],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header>
      <a class="brand" routerLink="/">Flowkey</a>
      <div class="actions">
        @if (index.error(); as failure) {
          <span class="alert" role="alert">
            Could not refresh the index.
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </span>
        }
        @if (index.status(); as status) {
          <span class="muted mono sub">Index: {{ status.withKeyAndBpm | number }} of {{ status.tracks | number }} tracks with key/BPM</span>
        }
        <a class="btn" routerLink="/labels">Labels</a>
        <button type="button" class="btn" [disabled]="index.refreshing()" (click)="index.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg> Refresh</button>
      </div>
    </header>
    <main><router-outlet /></main>
    <app-player-bar />
  `,
  styles: `
    :host { display: flex; flex-direction: column; min-height: 100vh; }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); padding: var(--space-4) var(--gutter); border-bottom: 1px solid var(--border); }
    .actions { display: flex; align-items: center; gap: var(--space-4); flex-wrap: wrap; }
    .brand { font-size: var(--text-lg); font-weight: 600; color: var(--text); text-decoration: none; }
    main { flex: 1; padding: var(--space-5) var(--gutter); }
  `,
})
export class App {
  protected readonly index = inject(IndexStore);

  constructor() {
    void this.index.load();
  }
}
