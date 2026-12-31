import { Component, signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { SearchFieldComponent } from './search-field.component';

@Component({ imports: [SearchFieldComponent], template: '<app-search-field [(query)]="query" placeholder="Search playlists" [label]="label()" />' })
class HostComponent {
  readonly query = signal('');
  readonly label = signal<string | undefined>(undefined);
}

describe('SearchFieldComponent', () => {
  let fixture: ComponentFixture<HostComponent>;

  beforeEach(async () => {
    fixture = TestBed.createComponent(HostComponent);
    await fixture.whenStable();
  });

  const field = (): HTMLInputElement => (fixture.nativeElement as HTMLElement).querySelector('input')!;
  const clear = (): HTMLButtonElement | null => (fixture.nativeElement as HTMLElement).querySelector('button');

  it('is named by what it searches, unless it is told more', async () => {
    expect(field().placeholder).toBe('Search playlists');
    expect(field().getAttribute('aria-label')).toBe('Search playlists');

    fixture.componentInstance.label.set('Search playlists to link to Flowing');
    await fixture.whenStable();

    expect(field().placeholder).toBe('Search playlists');
    expect(field().getAttribute('aria-label')).toBe('Search playlists to link to Flowing');
  });

  it('offers to clear only when it holds text; that keeps the focus in the field', async () => {
    expect(clear()).toBeNull();
    field().value = ' ';
    field().dispatchEvent(new Event('input'));
    await fixture.whenStable();
    expect(clear()?.getAttribute('aria-label')).toBe('Clear search');
    expect(clear()?.type).toBe('button');

    clear()!.focus();
    clear()!.click();
    await fixture.whenStable();

    expect(fixture.componentInstance.query()).toBe('');
    expect(field().value).toBe('');
    expect(document.activeElement).toBe(field());
    expect(clear()).toBeNull();
  });

  it('Escape clears it; only then is that Escape used up, so another one can close what the field is in', async () => {
    const escape = async (): Promise<KeyboardEvent> => {
      const event = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
      field().dispatchEvent(event);
      await fixture.whenStable();
      return event;
    };
    field().value = 'friday';
    field().dispatchEvent(new Event('input'));

    expect((await escape()).defaultPrevented).toBe(true);
    expect(fixture.componentInstance.query()).toBe('');
    expect((await escape()).defaultPrevented).toBe(false);
  });
});
