import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';

@Component({
  imports: [RouterLink, RouterOutlet],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header>
      <strong>Flowkey</strong>
      <a routerLink="/labels">Labels</a>
    </header>
    <main><router-outlet /></main>
  `,
  styles: `
    :host { display: block; font-family: system-ui, sans-serif; margin: 0 auto; padding: 1rem; }
    header { border-bottom: 1px solid #ddd; padding-bottom: 0.5rem; display: flex; gap: 1.5rem; align-items: baseline; }
  `,
})
export class App {}
