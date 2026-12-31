# Architecture: UI refresh

Starts from `docs/architecture.md` and the code as of 2026-12-30. Two new changes to a playlist (create, move), one new
query (search the DJ's library) and a new shell for the web app. No new service, context or table.

## Fit

```mermaid
flowchart LR
    subgraph web[web, Angular]
        shell[App shell<br/>new: sidebar in place of the header]
        set[Set screen<br/>two columns that scroll on their own]
        labels[Labels screen]
        bar[Player bar]
    end
    subgraph api[api, Library context]
        create[create-playlist<br/>new]
        move[move-track<br/>new]
        search[library-tracks query<br/>new]
        existing[playlists, suggestions,<br/>insert-track, remove-track<br/>unchanged]
    end
    db[(PostgreSQL)]
    source[MusicSource port<br/>new: create, move]
    adapters[Spotify adapter / fake]

    shell --> create
    shell --> existing
    set --> move
    set --> search
    set --> existing
    create --> source
    move --> source
    existing --> source
    source --> adapters
    create --> db
    move --> db
    search --> db
    existing --> db
```

- **Domain map**: unchanged. Everything on the server lands in `Library` (core); Spotify stays behind `MusicSource`.
- **Shell.** `App` becomes a fixed-height grid (`100dvh`): the test-data banner, the sidebar beside the screen, the player
  bar. Only the sidebar list and the two columns scroll. Under 1000px the sidebar slides in and the set screen shows one
  column at a time.
- **Sidebar.** Takes over the header (key/BPM count, read progress, Refresh, Log out, their error messages) and the
  playlist picker (search, recent, all, "More" per 20). It reuses `PlaylistPages`, `PlaylistSearchComponent` and the
  recent playlists in the browser's storage. The "Source code" link moves into it; the login screen keeps its own.
- **`/` without a picker.** It opens the playlist the DJ opened last; without one it says "Open a playlist, or create
  one".
- **Look.** The tokens in `styles.css` take the Dusk values, so most components follow by themselves. One small `app-key`
  component shows a key everywhere, its colour computed from the Camelot code.

## Endpoints

| Verb + route | Purpose |
| --- | --- |
| `POST /api/commands/create-playlist` | New: `{playlistId, name}`, the id made by the client as for a label. Creates an empty playlist in the source and indexes it; `204`. `400 invalid_playlist_name`, `409 change_refused`, `503 source_unavailable` |
| `POST /api/commands/move-track` | New: `{playlistId, snapshotId, from, to, source, reference}`: moves the item at `from`, which must hold that track, so that it ends at `to`. Errors as for `remove-track`, plus `400 invalid_command` for a `to` outside the playlist |
| `GET /api/playlists/{id}/library-tracks?q=` | New: the first 50 tracks of the DJ's library whose title and artists hold every word of `q`, newest found first, and the `total`. Each looks like a suggestion plus `inPlaylist`. Without `q`: the DJ's newest finds. `400 invalid_query` for text that is no UTF-8 or holds a NUL byte |

The search hangs under a playlist because a playlist only holds tracks with a reference in its own source.

## Data

No migration: a created playlist is a `playlist` row without items, and a move changes `playlist_item.position` (its unique
constraint is already checked at the end of the transaction) and `playlist.snapshot_id`. A moved item keeps its row and its
`added_at`; found on does not change.

- **Search**: the DJ's pool (`PoolReferences`: Liked songs and playlist items) → `source_reference` in the playlist's source →
  `recording`, with key/BPM, their BPM correction, labels and found on joined as for suggestions. Every word must occur
  literally in `lower(title + artists)`. One row per recording with the reference rule of suggestions, then sorted by
  found on, title, id; `LIMIT 50`. A draft without key, BPM and labels took 42 ms on the test library (1,841 recordings,
  2,880 places, a word that nearly every track matches). The DJ's library is about five times that, so roughly 0.2 s is
  expected; no search index now. Slice proof: measured on a library of the DJ's size, under 0.5 s.
- **A new playlist's place**: `source_position` stays null until the next library read, so under "All playlists" it comes
  last; it is on top under "Recent" at once, because it opens right away.

## Flow

Moving a track. The order is the one of insert and remove: check, change the source, then the index.

```mermaid
sequenceDiagram
    actor DJ
    participant Web
    participant Handler as MoveTrackHandler
    participant Sync as PlaylistIndexSync
    participant Source as MusicSource
    participant DB

    DJ->>Web: drops the track on its new place
    Web->>Web: shows the new order at once, changes locked
    Web->>Handler: POST move-track {from, to, track, snapshotId}
    Handler->>DB: lock the playlist, load it
    Handler->>Handler: Playlist.assertCanMove(from, to, track, snapshot)
    Handler->>Sync: ensureCurrent(playlist)
    Sync->>Source: items
    alt the source holds something else
        Sync->>DB: reload the playlist
        Handler-->>Web: 409 playlist_changed
        Web->>Web: shows the reloaded playlist and "try again"
    else
        Handler->>Source: move(playlist, from, to)
        Source-->>Handler: new snapshot id
        Handler->>DB: Playlist.moved(from, to, snapshot)
        Handler-->>Web: 204
        Web->>Handler: GET the playlist
    end
```

Creating a playlist: the handler holds the lock on the client's id. When the index has that id already it is done (a double
click or a retry); otherwise it validates the name, creates the playlist in the source and saves it with the id and snapshot
the source answered. The web app then opens `/set/<id>`, which shows "Pick a first track". Picking one is the existing
`insert-track` at position 0.

## Debugging & observability

The request id and the command log cover the new commands. A playlist's name is the DJ's text: the command log must not hold it
(names of playlists stay out of the logs, 2026-12-10). The Spotify call log shows the new calls.

## External

Spotify Web API, with the permissions Flowkey already has:

- Create: `POST /me/playlists` `{name}`. The playlist is public; Spotify ignores `public: false` ([spike.md](spike.md)).
- Move: `PUT /playlists/{id}/items` `{range_start, insert_before, range_length: 1}`. **The same call with `uris` replaces the
  whole playlist.** So the adapter builds this body in one place from two positions, and a test pins the exact body.

Tested with the maintainer's account ([spike.md](spike.md)): a move keeps the transitions it does not touch and every `added_at`; a
playlist that was just made can be read at once.

No new environment variables.

## One-way doors

- **A playlist's id made by the client** is our own id, never Spotify's, as for labels. Protects: other sources later.
- Nothing else: a wrong look, sidebar or search is changed by changing code. A playlist made in the DJ's Spotify is real, but the DJ
  can delete it there.

## Decisions

1. **A move is one reorder call, not remove and insert.** Two calls can stop halfway and lose the track, and an insert gives
   the track a new added date.
2. **The dropped order shows at once.** Without that the track jumps back for about a second, until Spotify has answered.
   When the change fails, the list shows the playlist as it is, with the error. Insert and remove keep waiting, as today.
3. **Drag and drop with `@angular/cdk`** (new dependency, from the Angular team, same version line as Angular). It brings
   touch, scrolling at the edges and the drop position. Alternative: our own pointer code, as in the mockup; no dependency,
   but we would own those edge cases. The arrow keys on the handle are ours either way.
4. **A new playlist is public in Spotify**, and the dialog says so: "New playlists are public on Spotify; you can make them
   private there." Changed after approval (2026-12-31): the plan was private, but Spotify ignores that.
5. **A crash between Spotify and our database** can leave an empty playlist in Spotify that Flowkey does not know yet; the
   next library read adds it. Trying again then makes a second one. Accepted: rare, and the DJ can delete it.
6. **Search on the server**, not over tracks loaded into the browser: the DJ's library is about 10,000 tracks.
7. **The font Figtree from the mockup is served by Flowkey itself** (open licence), not by Google, so no visitor data goes
   to Google and the page needs no other host.
8. **Built beside phase 3.** Both touch the Suggestions screen and the key/BPM count. Whichever merges second takes over the
   other's change; the tokens and the sidebar come first here, to keep that small.
