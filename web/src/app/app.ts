import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { PlayerBarComponent } from './player/player-bar.component';

@Component({
  imports: [RouterLink, RouterOutlet, PlayerBarComponent],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header>
      <a class="brand" routerLink="/">Flowkey</a>
      <a class="btn" routerLink="/labels">Labels</a>
    </header>
    <main><router-outlet /></main>
    <app-player-bar />
  `,
  styles: `
    :host { display: flex; flex-direction: column; min-height: 100vh; }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); padding: var(--space-4) var(--gutter); border-bottom: 1px solid var(--border); }
    .brand { font-size: var(--text-lg); font-weight: 600; color: var(--text); text-decoration: none; }
    main { flex: 1; padding: var(--space-5) var(--gutter); }
  `,
})
export class App {}
