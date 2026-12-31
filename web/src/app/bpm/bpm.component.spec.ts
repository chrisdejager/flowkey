import { ComponentFixture, TestBed } from '@angular/core/testing';
import { BpmFactor } from '../api/types';
import { BpmComponent } from './bpm.component';

describe('BpmComponent', () => {
  let fixture: ComponentFixture<BpmComponent>;

  async function shown(bpm: number | null, factor: BpmFactor): Promise<HTMLElement> {
    fixture = TestBed.createComponent(BpmComponent);
    fixture.componentRef.setInput('bpm', bpm);
    fixture.componentRef.setInput('factor', factor);
    await fixture.whenStable();
    return fixture.nativeElement as HTMLElement;
  }

  it('shows a BPM rounded, without a marker when the DJ did not correct it', async () => {
    const element = await shown(112.5, 1);

    expect(element.textContent.trim()).toBe('113');
    expect(element.querySelector('.marker')).toBeNull();
  });

  it('shows a dash for an unknown BPM', async () => {
    const element = await shown(null, 1);

    expect(element.textContent.trim()).toBe('–');
    expect(element.querySelector('.marker')).toBeNull();
  });

  it('marks nothing when the BPM is gone, though their correction stays', async () => {
    const element = await shown(null, 2);

    expect(element.textContent.trim()).toBe('–');
    expect(element.querySelector('.marker')).toBeNull();
  });

  it('marks a doubled BPM and says what it was', async () => {
    const element = await shown(112.11, 2);

    expect(element.textContent.trim()).toBe('112');
    const marker = element.querySelector('.marker');
    expect(marker?.getAttribute('role')).toBe('img');
    expect(marker?.getAttribute('aria-label')).toBe('corrected ×2 from 56');
    expect(marker?.getAttribute('title')).toBe('Corrected ×2 from 56');
  });

  it('marks a halved BPM and says what it was', async () => {
    const element = await shown(61, 0.5);

    expect(element.textContent.trim()).toBe('61');
    expect(element.querySelector('.marker')?.getAttribute('aria-label')).toBe('corrected ½ from 122');
  });
});
