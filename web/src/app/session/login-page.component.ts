import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

/** What a refused login (/login?error=…, from CallbackAuthenticator) says; any other code gets the general text. */
const NOT_ALLOWED =
  'Spotify did not let this account in. Flowkey is in a closed test: ask the maintainer to add your Spotify account, then log in again.';
const LOGIN_FAILED = 'Logging in did not work. Please try again.';

/**
 * Route /login: what Flowkey is and "Log in with Spotify", a plain link to /api/auth/login (the API redirects on to
 * the music source and back to /api/auth/callback). On fakes the same button logs in the fake identity.
 */
@Component({
  selector: 'app-login-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <section class="card box" aria-labelledby="login-title">
      <h1 id="login-title">Flowkey</h1>
      <p class="note">Build your sets from your own Spotify library: see which earlier sets a track was in, play it, and drop it into your playlist.</p>
      <a class="btn spotify" href="/api/auth/login">Log in with Spotify</a>
      @if (message(); as text) {
        <p class="alert" role="alert">{{ text }}</p>
      }
      <p class="note sub">Playing tracks needs Spotify Premium and the Spotify app open on a device.</p>
    </section>
  `,
  styles: `
    :host { display: flex; justify-content: center; align-items: center; min-height: 80vh; }
    .box { width: 100%; max-width: 440px; padding: 32px; display: flex; flex-direction: column; gap: var(--space-4); }
    .spotify { justify-content: center; min-height: var(--touch-large); background: var(--spotify); border-color: var(--spotify); color: var(--bg); font-weight: 700; }
    /* As specific as .btn:hover in styles.css, which would take its green away. */
    .btn.spotify:hover:not(:disabled) { background: var(--spotify); filter: brightness(1.1); }
  `,
})
export class LoginPageComponent {
  /** The ?error= of a refused login. */
  readonly error = input<string>();

  protected readonly message = computed(() => {
    const error = this.error();
    if (error === undefined) {
      return null;
    }
    return error === 'not_allowed' ? NOT_ALLOWED : LOGIN_FAILED;
  });
}
