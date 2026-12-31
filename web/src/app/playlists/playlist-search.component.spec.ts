import { Component, signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { PlaylistSearchComponent } from './playlist-search.component';

@Component({ imports: [PlaylistSearchComponent], template: '<app-playlist-search [(query)]="query" />' })
class HostComponent {
  readonly query = signal('');
}

describe('PlaylistSearchComponent', () => {
  let fixture: ComponentFixture<HostComponent>;

  beforeEach(async () => {
    fixture = TestBed.createComponent(HostComponent);
    await fixture.whenStable();
  });

  const field = (): HTMLInputElement => (fixture.nativeElement as HTMLElement).querySelector('input')!;
  const clear = (): HTMLButtonElement | null => (fixture.nativeElement as HTMLElement).querySelector('button');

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
});
