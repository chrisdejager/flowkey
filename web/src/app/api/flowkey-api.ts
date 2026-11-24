import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { CreateLabel, InsertTrack, Label, LabelPlaylistLink, PlaylistDetail, PlaylistSummary, RemoveTrack, Suggestions } from './types';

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

  /** Answers 204 without a body; a refusal is an HttpErrorResponse with ApiError. */
  async insertTrack(command: InsertTrack): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/insert-track', command));
  }

  /** Answers 204 without a body; a refusal is an HttpErrorResponse with ApiError. */
  async removeTrack(command: RemoveTrack): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/remove-track', command));
  }

  labels(): Promise<readonly Label[]> {
    return firstValueFrom(this.http.get<readonly Label[]>('/api/labels'));
  }

  /** Answers 204 without a body (also for the same id again); a refusal is an HttpErrorResponse with ApiError. */
  async createLabel(command: CreateLabel): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/create-label', command));
  }

  async linkLabelPlaylist(command: LabelPlaylistLink): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/link-label-playlist', command));
  }

  async unlinkLabelPlaylist(command: LabelPlaylistLink): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/unlink-label-playlist', command));
  }
}
