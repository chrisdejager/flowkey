import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { Label, PlaylistSummary } from '../api/types';

/** A failed load, with the request id she can pass on (docs/debugging.md). */
export interface LoadFailure {
  readonly requestId: string | null;
}

/** A refused or failed command: the API's error code, the request id, and the name she tried to create (empty for a link or unlink). */
export interface CommandFailure extends LoadFailure {
  readonly code: string | null;
  readonly name: string;
}

/**
 * The state of the labels screen: her labels with the playlists that feed them, and her playlists to link. Every
 * command is followed by a fresh GET /api/labels, so the screen shows what the API has.
 */
@Injectable()
export class LabelsStore {
  private readonly api = inject(FlowkeyApi);

  private readonly labelsState = signal<readonly Label[] | null>(null);
  private readonly playlistsState = signal<readonly PlaylistSummary[]>([]);
  private readonly loadFailure = signal<LoadFailure | null>(null);
  private readonly busyState = signal(false);
  private readonly commandFailure = signal<CommandFailure | null>(null);
  /** The id of the create she is trying: a retry of the same name sends it again, so the API creates the label once. */
  private attempt: { readonly name: string; readonly id: string } | null = null;

  /** Null while loading. */
  readonly labels = this.labelsState.asReadonly();
  /** All her playlists, for the link choice; none until loaded. */
  readonly playlists = this.playlistsState.asReadonly();
  readonly failure = this.loadFailure.asReadonly();
  /** True while a command is on its way: the controls wait, so a second click changes nothing. */
  readonly busy = this.busyState.asReadonly();
  readonly error = this.commandFailure.asReadonly();

  async load(): Promise<void> {
    try {
      const [labels, playlists] = await Promise.all([this.api.labels(), this.api.playlists()]);
      this.labelsState.set(labels);
      this.playlistsState.set(playlists);
    } catch (failure: unknown) {
      this.loadFailure.set({ requestId: requestIdOf(failure) });
    }
  }

  /** Creates a label; true when it is there now (also when it already was, from an earlier try). */
  create(name: string): Promise<boolean> {
    const trimmed = name.trim();
    if (trimmed === '') {
      return Promise.resolve(false);
    }
    const attempt = this.attempt?.name === trimmed ? this.attempt : { name: trimmed, id: crypto.randomUUID() };
    this.attempt = attempt;
    return this.command(async () => {
      await this.api.createLabel({ labelId: attempt.id, name: trimmed });
      this.attempt = null;
    }, trimmed);
  }

  link(labelId: string, playlistId: string): Promise<boolean> {
    return this.command(() => this.api.linkLabelPlaylist({ labelId, playlistId }), '');
  }

  /**
   * Links several playlists with the existing link command, one call each (idempotent on the API): no new endpoint for
   * what is a loop. On a failure the ones before it are linked; the labels are shown again so she sees which.
   */
  linkMany(labelId: string, playlistIds: readonly string[]): Promise<boolean> {
    return this.command(async () => {
      try {
        for (const playlistId of playlistIds) {
          await this.api.linkLabelPlaylist({ labelId, playlistId });
        }
      } catch (failure: unknown) {
        await this.api.labels().then((labels) => this.labelsState.set(labels), () => undefined);
        throw failure;
      }
    }, '');
  }

  unlink(labelId: string, playlistId: string): Promise<boolean> {
    return this.command(() => this.api.unlinkLabelPlaylist({ labelId, playlistId }), '');
  }

  private async command(send: () => Promise<void>, name: string): Promise<boolean> {
    if (this.busyState()) {
      return false;
    }
    this.busyState.set(true);
    this.commandFailure.set(null);
    try {
      await send();
      this.labelsState.set(await this.api.labels());
      return true;
    } catch (failure: unknown) {
      this.commandFailure.set({ code: errorCodeOf(failure), requestId: requestIdOf(failure), name });
      return false;
    } finally {
      this.busyState.set(false);
    }
  }
}
