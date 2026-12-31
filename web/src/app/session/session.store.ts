import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { Me } from '../api/types';

/** Who is logged in (GET /api/me), for the guard, the sidebar and the banner. */
@Injectable({ providedIn: 'root' })
export class SessionStore {
  private readonly api = inject(FlowkeyApi);
  private readonly meState = signal<Me | null>(null);

  /** Null until loaded, and when nobody is logged in. */
  readonly me = this.meState.asReadonly();

  /** Null when nobody is logged in (401); any other failure is thrown, so the caller decides. */
  async load(): Promise<Me | null> {
    try {
      this.meState.set(await this.api.me());
    } catch (failure: unknown) {
      if (!(failure instanceof HttpErrorResponse) || failure.status !== 401) {
        throw failure;
      }
      this.meState.set(null);
    }
    return this.meState();
  }

  async logout(): Promise<void> {
    await this.api.logout();
    this.meState.set(null);
  }
}
