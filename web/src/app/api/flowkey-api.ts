import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { PlaylistSummary } from './types';

/** The one place that knows the API's URLs. Every call is a promise: one request, one answer. */
@Injectable({ providedIn: 'root' })
export class FlowkeyApi {
  private readonly http = inject(HttpClient);

  playlists(): Promise<readonly PlaylistSummary[]> {
    return firstValueFrom(this.http.get<readonly PlaylistSummary[]>('/api/playlists'));
  }
}
