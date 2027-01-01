import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import {
  About,
  CorrectBpm,
  CreateLabel,
  CreatePlaylist,
  FoundTracks,
  IndexStatus,
  InsertTrack,
  Label,
  LabelPlaylistLink,
  LibraryReadStatus,
  LikeTrack,
  ListedDevice,
  Me,
  MoveTrack,
  PlayCommand,
  PlayOnCommand,
  PlayerSnapshot,
  PlaylistDetail,
  PlaylistOfTrack,
  PlaylistPage,
  PlaylistSummary,
  RefreshSourcePlaylist,
  RemoveTrack,
  SeekCommand,
  SetVolumeCommand,
  Suggestions,
  SuggestionsQuery,
  SyncReason,
} from './types';

/** How many playlists a page of GET /api/playlists holds: the sidebar's first page, and each "More". */
export const PLAYLIST_PAGE_SIZE = 20;

/** The one place that knows the API's URLs. Every call is a promise: one request, one answer. */
@Injectable({ providedIn: 'root' })
export class FlowkeyApi {
  private readonly http = inject(HttpClient);

  /** A page of the DJ's playlists whose name holds the query (all for ''), in their library's order, from the offset on. */
  playlists(query: string, offset: number, limit: number = PLAYLIST_PAGE_SIZE): Promise<PlaylistPage> {
    return firstValueFrom(this.http.get<PlaylistPage>('/api/playlists', { params: { q: query, offset, limit } }));
  }

  /** The DJ's playlists with these ids (at most 20), in that order; an id that is not one of theirs is left out. */
  async playlistsById(ids: readonly string[]): Promise<readonly PlaylistSummary[]> {
    return (await firstValueFrom(this.http.get<PlaylistPage>('/api/playlists', { params: { ids: ids.join(',') } }))).items;
  }

  playlist(id: string): Promise<PlaylistDetail> {
    return firstValueFrom(this.http.get<PlaylistDetail>(`/api/playlists/${encodeURIComponent(id)}`));
  }

  /** The defaults (no label, newest found) are left out of the URL, as the API takes them when they are missing. */
  suggestions(playlistId: string, position: number, query: SuggestionsQuery): Promise<Suggestions> {
    const params: Record<string, string> = {
      ...(query.labels.length > 0 && { labels: query.labels.join(',') }),
      ...(query.sort !== 'found' && { sort: query.sort }),
    };
    return firstValueFrom(
      this.http.get<Suggestions>(`/api/playlists/${encodeURIComponent(playlistId)}/items/${position}/suggestions`, { params }),
    );
  }

  /** The tracks of the DJ's library whose title and artists hold every word of the query ('' for their newest finds), for this playlist. */
  libraryTracks(playlistId: string, query: string): Promise<FoundTracks> {
    return firstValueFrom(this.http.get<FoundTracks>(`/api/playlists/${encodeURIComponent(playlistId)}/library-tracks`, { params: { q: query } }));
  }

  /** The other playlists that hold the track at a position, alphabetically. */
  playlistsOfTrack(playlistId: string, position: number): Promise<readonly PlaylistOfTrack[]> {
    return firstValueFrom(
      this.http.get<readonly PlaylistOfTrack[]>(`/api/playlists/${encodeURIComponent(playlistId)}/items/${position}/playlists`),
    );
  }

  /** Answers 204 without a body, also for the same id again; a refusal is an HttpErrorResponse with ApiError. */
  async createPlaylist(command: CreatePlaylist): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/create-playlist', command));
  }

  /** Answers 204 without a body; a refusal is an HttpErrorResponse with ApiError. */
  async insertTrack(command: InsertTrack): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/insert-track', command));
  }

  /** Answers 204 without a body; a refusal is an HttpErrorResponse with ApiError. */
  async removeTrack(command: RemoveTrack): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/remove-track', command));
  }

  /** Answers 204 without a body; a refusal is an HttpErrorResponse with ApiError. */
  async moveTrack(command: MoveTrack): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/move-track', command));
  }

  /** Answers 204 without a body, also for the same factor again; the caller reads the lists again after. */
  async correctBpm(command: CorrectBpm): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/correct-bpm', command));
  }

  /** Answers 204 without a body, whether or not the playlist changed; the caller reads it again after. */
  async refreshSourcePlaylist(command: RefreshSourcePlaylist): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/refresh-source-playlist', command));
  }

  /** Where the source of the version that runs is; needs no login. */
  about(): Promise<About> {
    return firstValueFrom(this.http.get<About>('/api/about'));
  }

  /** Who is logged in; 401 not_logged_in without a session. */
  me(): Promise<Me> {
    return firstValueFrom(this.http.get<Me>('/api/me'));
  }

  /** Ends the session and the remember-me cookie; answers 204. */
  async logout(): Promise<void> {
    await firstValueFrom(this.http.post('/api/auth/logout', {}));
  }

  /** The DJ's latest library read; 404 before the first. */
  libraryRead(): Promise<LibraryReadStatus> {
    return firstValueFrom(this.http.get<LibraryReadStatus>('/api/sync'));
  }

  /** Queues a read of the DJ's whole library (none when one is on its way); answers 204 at once, libraryRead() follows it. */
  async refreshIndex(): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/refresh-index', {}));
  }

  indexStatus(): Promise<IndexStatus> {
    return firstValueFrom(this.http.get<IndexStatus>('/api/index'));
  }

  /** Answers 204 without a body; 409 no_active_device when Spotify has no device to play on. */
  async play(command: PlayCommand): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/play', command));
  }

  async pause(): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/pause', {}));
  }

  async seek(command: SeekCommand): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/seek', command));
  }

  /** Goes on where Spotify paused, in its own context and queue; 409 no_active_device as play. */
  async resume(): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/resume', {}));
  }

  /** What Spotify plays now: asked once at the DJ's moment (focus back, the end of a track), never on a timer. */
  player(reason: SyncReason): Promise<PlayerSnapshot> {
    return firstValueFrom(this.http.get<PlayerSnapshot>('/api/player', { params: { reason } }));
  }

  /** The DJ's devices: asked once each time the DJ opens the device menu; empty when no Spotify app is open. */
  devices(): Promise<readonly ListedDevice[]> {
    return firstValueFrom(this.http.get<readonly ListedDevice[]>('/api/player/devices'));
  }

  /** Moves what plays to that device, playing or paused as it was; 404 unknown_device, 409 no_active_device. */
  async playOn(command: PlayOnCommand): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/play-on', command));
  }

  /** Sets the volume of the device it plays on; 409 volume_not_allowed (it sets its own), 409 no_active_device. */
  async setVolume(command: SetVolumeCommand): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/set-volume', command));
  }

  /** Adds a track to the DJ's Liked songs; 409 permission_missing when they have to log in once more for it. */
  async likeTrack(command: LikeTrack): Promise<void> {
    await firstValueFrom(this.http.post('/api/commands/like-track', command));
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
