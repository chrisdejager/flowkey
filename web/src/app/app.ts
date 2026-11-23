import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterOutlet } from '@angular/router';

@Component({
  imports: [RouterOutlet],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header><strong>Flowkey</strong></header>
    <main><router-outlet /></main>
  `,
  styles: `
    :host { display: block; font-family: system-ui, sans-serif; margin: 0 auto; padding: 1rem; }
    header { border-bottom: 1px solid #ddd; padding-bottom: 0.5rem; }
  `,
})
export class App {}
