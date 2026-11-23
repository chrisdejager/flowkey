import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { PlaylistDetail, PlaylistSummary, Suggestions } from './types';

/** The one place that knows the API's URLs. Every call is a promise: one request, one answer. */
@Injectable({ providedIn: 'root' })
export class FlowkeyApi {
  private readonly http = inject(HttpClient);

  playlists(): Promise<readonly PlaylistSummary[]> {
    return firstValueFrom(this.http.get<readonly PlaylistSummary[]>('/api/playlists'));
  }

  playlist(id: string): Promise<PlaylistDetail> {
    return firstValueFrom(this.http.get<PlaylistDetail>(`/api/playlists/${encodeURIComponent(id)}`));
  }

  suggestions(playlistId: string, position: number): Promise<Suggestions> {
    return firstValueFrom(
      this.http.get<Suggestions>(`/api/playlists/${encodeURIComponent(playlistId)}/items/${position}/suggestions`),
    );
  }
}
