import { TestBed } from '@angular/core/testing';
import { KeyComponent } from './key.component';

describe('KeyComponent', () => {
  async function shown(code: string | null): Promise<HTMLElement> {
    const fixture = TestBed.createComponent(KeyComponent);
    fixture.componentRef.setInput('code', code);
    await fixture.whenStable();
    return fixture.nativeElement as HTMLElement;
  }

  it('writes the key out, on its own colour', async () => {
    const element = await shown('8A');

    expect(element.textContent).toBe('8A');
    expect(element.querySelector<HTMLElement>('.pill')?.style.getPropertyValue('--key')).toBe('oklch(0.7 0.14 230)');
  });

  it('shows a dash without a colour for an unknown key', async () => {
    const element = await shown(null);

    expect(element.textContent).toBe('–');
    expect(element.querySelector('.pill')).toBeNull();
  });
});
