# Slices: UI refresh

Build order. Every slice ends with `make quality` green, `make e2e` green when it touches a flow, and a feedback moment on
its preview. Each updates `docs/architecture.md` and `docs/design.md` for what it changes. Files and tests per part are in
[03-program-design.md](03-program-design.md).

### 1. Sidebar and columns that scroll (walking skeleton)
After it: the DJ's playlists stay beside the set, one click opens another one, and a long playlist scrolls by itself while the
matches stay in view. Still in today's colours. The shell in `app.ts`, `SidebarComponent` with `PlaylistNavComponent` and
`LibraryStatusComponent`, `RecentPlaylists`, the home page that goes on to the DJ's last playlist, and the set page's
two scrolling columns. The header and the picker go; their tests move along. Until slice 6 a narrow screen simply
stacks: the sidebar on top at a limited height, then the columns, and the page scrolls as it does today. The end-to-end
test of the success metric (from track 40, one click, no page scroll).
- Depends on: none

### 2. The Dusk look and a colour per key
After it: the whole app looks like the mockup, the login and labels screens too, and every key has its colour. The tokens,
Figtree served by Flowkey, `KeyComponent`, the label colours, and Suggestions as rows with the tabs, filters and sort line
as in the mockup; the release year and the key and BPM difference stay as small text.
- Depends on: 1

### 3. Search the DJ's library
After it: a third tab, "Search", finds any track in their library by title or artist, and the DJ inserts it like a suggestion.
`library-tracks` end to end (query, endpoint, store, component) and `features/search.feature`. Proof also: the query
measured on a library of about 10,000 tracks, under 0.5 s.
- Depends on: 2

### 4. Create a playlist
After it: "New playlist" makes a playlist in Spotify and opens it, the DJ picks a first track from their library and goes on with
its matches. `create-playlist` end to end, `#[NotLogged]`, the dialog with the text about public playlists,
`insertFirst`, `features/new-playlist.feature` and the end-to-end flow up to inserting a match.
- Depends on: 3 (the first track is picked with its search)

### 5. Move a track
After it: the DJ drags a track to another place, or moves it with the arrow keys and Enter, and it moves in Spotify too.
`move-track` end to end, `@angular/cdk`, `moving.ts`, the preview and refusals in `SetStore`, `features/move.feature` and
dragging in the end-to-end flow of slice 4. After the deploy the maintainer moves one track on their own account.
- Depends on: 4 (extends its end-to-end flow; both change `MusicSource` and `SetStore`)

### 6. Narrow screens and collapsing
After it: on a tablet or phone the sidebar slides in and the DJ switches between "Playlist" and "Matches"; on a laptop
the sidebar collapses to its icons and stays that way in this browser.
- Depends on: 5 (dragging must work on a touch screen in this layout)

Then the wrap-up: the spec, architecture and design docs checked against the code, and the roadmap updated.
