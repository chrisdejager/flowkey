# Design

The look of the web app, taken from the Gate 1 mockups (`docs/plans/phase-1-interaction/mockups/`). Everything is plain
CSS: tokens and shared classes live in `web/src/styles.css`; a component's own `styles:` block holds only its layout
and uses the tokens (`var(--accent)`), never a literal colour. Later slices style their parts from this page.

## Tokens (`:root` in `styles.css`)

| Group | Tokens | Use |
| --- | --- | --- |
| Surfaces | `--bg` #111316, `--surface` #181b20 (cards), `--surface-inset`, `--surface-raised`, `--surface-hover` | page, card, inset area, chip-like boxes, row hover |
| Lines | `--border` (cards, headers), `--border-row` (between rows), `--border-control` (inputs) | |
| Text | `--text`, `--text-muted`, `--danger` | `--danger` for errors and destructive hovers |
| Selection | `--accent` #7cc4f5, `--accent-bg` | the selected track, the active tab, links |
| Candidate | `--candidate` #f2a541, `--candidate-bg`, `--candidate-text` | the candidate row and the dashed insert slots |
| Spotify | `--spotify` #1db954 | only the "Log in with Spotify" button (Spotify's own green) |
| Shape | `--radius-control` 8px, `--radius-card` 12px, `--radius-pill` | |
| Space | `--space-1..5` (4, 8, 12, 16, 24), `--gutter` 28px (16px on phones), `--touch` 36px, `--touch-large` 44px | every clickable thing is at least `--touch` high |
| Type | `--font` (Inter, system-ui), `--text-sm/md/base/lg` 12/13/14/20px | numbers use tabular figures (set on `body`) |

## Components

| Class | Use |
| --- | --- |
| `.card` + `.card-head` | every block of content: source playlist, selected track, suggestions, labels. The head holds the `h1`/`h2` and a `.muted.sub` count |
| `.scroll` | wraps a wide table or list inside a card, so only the card scrolls sideways, never the page |
| `.btn` (+ `.icon`, `.ghost`) | text button, round icon-only button, quiet button; also on `<a>` for navigation |
| `.chip` + `.chip-0..4` | a label; the colour comes from `labelChipClass(sortOrder)` (`labels/label-colour.ts`): her labels in the order she made them take the five colours in turn and cycle after five; `.chip-none` while a label is unknown. `LabelPalette` knows the order, so a label has one colour on every screen. In a track row (source playlist, suggestions) the chips sit right-aligned against the Key column, vertically centred beside title and artist; mode Playlists gives them their own column |
| `app-playlist-search` | the search field of "Open a playlist" and of linking playlists to a label: an `input[type=text]` (`role=searchbox`, "Search playlists") at `--touch-large` height; Enter reports, Escape clears. In the picker it sits centred in the card under the head, with a `.muted` hint line below (without a query: "Recently opened", or the first playlists and a hint to search) |
| checkbox list (in `LinkPlaylistsComponent`) | one row per hit under `app-playlist-search`: a `label` of at least `--touch` height with a checkbox (`accent-color: --accent`) and the name, the track count (`.muted`) on the right; a playlist that is linked already has a disabled, checked box and says "linked". Above it two `.btn.ghost` buttons, "Select all" and "Deselect all" (over the hits), below it one `.btn` "Link N playlists" (disabled at 0) |
| `.filter` (in `SuggestionsComponent`) | a pill button of the multi-select label filter: `aria-pressed="true"` gets `--accent-bg`, `--accent` border and text; one per label, in her label order. Next to it a `select` for the sort (newest found, newest release, closest BPM) |
| `.plrow` (in `PlaylistsModeComponent`) | one playlist of the selected track in mode Playlists: a full-width button with ▸/▾, the name and "#position of count"; the opened playlist follows it in a `--surface-inset` block with a table (selected row `--accent`, candidate row `--candidate`, "already in source playlist" in the muted artists line) and a `--accent` "Show all (n)" link |
| `.test-data` (in `App`) | the test-data banner, the first thing on every screen with a header, above it: a `<p role="note">` on `--surface-raised` with a `--border` line below, centred `--text-md` text in `--text-muted` with "Test data" in `--text` (600). Not dismissible, part of the page flow (not sticky), so it only pushes the header down. Only when the app runs on fakes (`GET /api/me` → `testData`); on her real library there is none |
| `LoginPageComponent` (`/login`) | a bare screen (no banner, header or player bar): one centred `.card` of at most 440px with 32px padding: "Flowkey" (`--text-lg`, 600), a `.note` saying what Flowkey is, "Log in with Spotify" as a full-width `.btn` link of `--touch-large` height in `--spotify` green with `--bg` text (600), an `.alert` after a refused login (`?error=not_allowed`: the closed-test text that names Chris; any other: "Logging in did not work. Please try again."), and a `.note.sub` that playing needs Spotify Premium and the app open on a device. On fakes the same button logs in the fake identity |
| `ReadingPageComponent` (`/reading`) | a bare screen like the login: "Reading your Spotify library", a `.note` on what is read and that she can close the page, a `progress` bar (full width, 8px, `accent-color: --accent`, "Playlists read") with under it `.counts` in tabular figures (`font-variant-numeric: tabular-nums`, the mockup's `mono`, so the numbers do not jump as they count): "612 of 1,503 playlists" on the left and a `.muted` "Liked songs: to do" (then "done") on the right (`aria-live="polite"`); until her playlists are listed the bar has no value and the line says "Listing your playlists…"; a library without playlists shows "0 of 0 playlists" and a full bar (also in the header). Then a `.note.sub` "When it is done, you choose a playlist to work on." A failed read (also one that stalled) or a failed check replaces the bar with an `.alert` (with the request id when there is one) and a `.btn` "Try again" |
| `PlayerBarComponent` (`app-player-bar`, under `main` in `App`) | the sticky `--surface` footer with a `--border` top line: −10, play/pause (the round `--touch-large` button in `--text` on `--bg`), +10, title with artists · key · BPM (`app-bpm`, so a corrected BPM is marked), the progress (`input[type=range]` in `--accent`) between elapsed time and duration. Frozen: `grayscale(1)` and 55% opacity, controls disabled, "Frozen" on the right; stopped says "Stopped". A refusal sits above the controls as `.alert` (for `no_active_device` with a link that opens the track in Spotify). On the set screen it is pinned (`[pinned]`, set by `App` while a `/set/:playlistId` route is open): always there, and before anything was played it is idle — "Nothing playing" with the hint "Play a track from a list.", 0:00 / 0:00, every control disabled, `grayscale(1)` and 55% opacity on everything but a refusal. On other screens only there once something was played or refused |
| `PlayButtonComponent` (`app-play-button`) | the round `.btn.icon` with a play triangle, first column of every track row (source playlist, suggestions, opened playlist), a sibling of the row's own button, never inside it; a row of the source or an opened playlist hands it its `playlistId`, so the track plays as part of that playlist |
| `BpmComponent` (`app-bpm`) | a BPM wherever one shows (source playlist, suggestions, opened playlist, selected track, player bar): rounded, "–" when unknown. A corrected BPM (US10) carries a 5px `--accent` dot raised to the top of the digits, `role="img"` with "corrected ×2 from 56" as its label and (capitalised) title: small and quiet, but visible on the selected row's `--accent-bg` too |
| `TrackOptionsComponent` (`app-track-options`) | the row options menu, at the very end of a track row (the source playlist's row after the remove button, a last 44px `td` in the tables under a visually hidden "More options" header). A ⋯ `.btn.ghost.icon` (`aria-haspopup="menu"`, `aria-expanded`, named "More options for …") opens a `role="menu"` fixed to the viewport, below ⋯ or above it near the bottom, its right edge in line with ⋯: `--surface-raised`, a `--border-control` line, `--radius-control`, a soft shadow, at least 168px wide. Its `role="menuitem"` buttons are `--touch` high, `--text-md`, `--surface-hover` when hovered or focused, disabled while a correction, refresh or change is on its way (`SetStore.correctionWaits`). Items now: "BPM ×2" and "BPM ½", or "Reset BPM (56)" once corrected; a track without a BPM has no ⋯ at all. Opening focuses the first item, the arrows move between the items; Escape, a click outside, Tab, scrolling or resizing closes it, Escape and a choice give the focus back to ⋯. `visibility: hidden` (it keeps its slot, so nothing shifts) until the row is hovered or holds keyboard focus (`:has(:focus-visible)`), and while the menu is open; the row's component reveals it. A failed correction shows an `.alert` above the columns |
| `.muted`, `.sub`, `.note`, `.alert` | secondary text, small text, explanatory paragraph, error message |
| `.visually-hidden` | a heading screen readers need but the design does not show |

Rows are not shared classes, they are layout of their component, built the same way: a CSS grid with fixed columns for
number, key and BPM, `box-shadow: inset 3px 0 0 <colour>` for the selection marker (`--accent` selected, `--candidate`
candidate), a `--border-row` line below. Hovering a row gives all of it, its play and remove buttons included,
`--surface-hover` (a selected row keeps `--accent-bg`). Column headers above the rows are `--text-muted`, 500,
`--text-sm`, with a `--border` line below; the tables of the right column use `thead`, the source playlist (a list) a
`.head` row on the same grid as its rows (#, Track, Key, BPM), `aria-hidden` because each row's button already reads
its values. Insert slots are a full-width dashed `--candidate` button of `--touch-large` height. Controls that only matter now
and then, like the row options menu (⋯), show on hover of their row only (Chris: keep the interface clean).

## Layout

Above the header the test-data banner ("**Test data** — this is a sample library. Real Spotify connection coming soon."), on every screen with a header, on fakes only. The login and reading screens are bare: only their card, centred. Header: brand on the left, on the right the index status (`Index: 7,412 of 10,083 tracks with key/BPM`, muted mono, hidden until loaded), `Labels`, a `Refresh` button with a refresh icon (disabled while the library read it queued is on its way; meanwhile, between `Labels` and `Refresh`, a `.muted.sub` "Reading 612 of 1,503 playlists" with a 96×6px `progress` bar in `--accent`, or "Reading your library…" until her playlists are listed, so she sees it move while she keeps working; also after a reload, when a read is on its way), then "Signed in as <name>" (`.muted.sub`) and a `.btn.ghost` "Log out", which ends the session and opens the login screen; a failed refresh shows a danger-coloured message with the request id. The source playlist's card head has an icon button `Refresh source playlist` on the right (disabled while it runs). `main` is a
flex row that wraps: the left column (`flex: 1 1 420px`) and the right column (`flex: 1.5 1 560px`) go under each other
below about 1050px; the labels screen is one card. Above the content a `nav` of `.btn.ghost` links: "All playlists"
on the set and labels screens; on a set screen `Labels` in the header opens `/labels?from=<playlistId>`, and the labels
screen then shows "Back" to that playlist instead of "All playlists". Under 560px the gutter shrinks to 16px and the labels screen drops
to one column. Mode tabs are a `nav` of two buttons (Suggestions, Playlists) with a 2px `--accent` underline on the active one (`aria-current="page"`).
