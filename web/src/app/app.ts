import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';

@Component({
  imports: [RouterLink, RouterOutlet],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header>
      <a class="brand" routerLink="/">Flowkey</a>
      <a class="btn" routerLink="/labels">Labels</a>
    </header>
    <main><router-outlet /></main>
  `,
  styles: `
    :host { display: block; }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); padding: var(--space-4) var(--gutter); border-bottom: 1px solid var(--border); }
    .brand { font-size: var(--text-lg); font-weight: 600; color: var(--text); text-decoration: none; }
    main { padding: var(--space-5) var(--gutter); }
  `,
})
export class App {}
