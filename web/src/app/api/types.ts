/** The response and command types of the Flowkey API (the controllers in api/src/<Context>/UI/Http). */

/** One line of GET /api/playlists. */
export interface PlaylistSummary {
  readonly id: string;
  readonly name: string;
  readonly trackCount: number;
  /** She owns it or collaborates on it, so Flowkey may insert and remove. */
  readonly editable: boolean;
}

/** The body of every API error (Shared\UI\ApiExceptionSubscriber). */
export interface ApiError {
  readonly error: string;
  readonly requestId: string;
}
