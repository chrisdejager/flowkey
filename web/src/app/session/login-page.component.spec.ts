import { TestBed } from '@angular/core/testing';
import { LoginPageComponent } from './login-page.component';

describe('LoginPageComponent', () => {
  function render(error?: string): HTMLElement {
    const fixture = TestBed.createComponent(LoginPageComponent);
    if (error !== undefined) {
      fixture.componentRef.setInput('error', error);
    }
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  it('says what Flowkey is and links "Log in with Spotify" to the API login', () => {
    const root = render();

    expect(root.querySelector('h1')?.textContent).toBe('Flowkey');
    const login = root.querySelector('a');
    expect(login?.textContent).toBe('Log in with Spotify');
    expect(login?.getAttribute('href')).toBe('/api/auth/login');
    expect(root.querySelector('[role=alert]')).toBeNull();
  });

  it('tells a refused tester to ask the maintainer', () => {
    expect(render('not_allowed').querySelector('[role=alert]')?.textContent.trim()).toBe(
      'Spotify did not let this account in. Flowkey is in a closed test: ask the maintainer to add your Spotify account, then log in again.',
    );
  });

  it.each(['login_failed', 'something_else'])('says a %s login did not work', (error) => {
    expect(render(error).querySelector('[role=alert]')?.textContent.trim()).toBe('Logging in did not work. Please try again.');
  });
});
