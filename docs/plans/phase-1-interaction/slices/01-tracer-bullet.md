# Slice 1 — Tracer bullet

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 1a. Stack — done 2026-11-23: `compose.yaml` (php 8.5-FPM, nginx, db PostgreSQL 18, web Angular dev server;
  host ports `FLOWKEY_HTTP_PORT` 8080 and `FLOWKEY_WEB_PORT` 4300, db not published), `Makefile` as the only
  interface, `docker/php/` (dev image with Xdebug in trigger mode) with `docker/php-image-tag.sh` and
  `.github/workflows/php-image.yml`, `docker/nginx/default.conf` (request id at the edge). Proven: `make setup` from
  the stack down, all containers healthy.
- [x] 1b. Symfony 8.1 in `api/` — done: skeleton plus the packages of Gate 3 (least confident decision 9), every
  version pinned exactly in `composer.json`; the recipe's `AGENTS.md` deleted. No Behat yet: its first scenarios
  are slice 2's.
- [x] 1c. Shared building blocks — done: `CommandBus` + `MessengerCommandBus` (synchronous), `CommandLoggingMiddleware`
  (name, payload, outcome, duration), `RequestIdSubscriber` + `RequestIdProcessor`, `ErrorCodeMap` +
  `ApiExceptionSubscriber` (`{"error", "requestId"}` for every error under `/api/`), Monolog JSON to stderr.
  Adapted from another project's proven versions, with their tests. Proven: `RequestIdTest`, `ErrorBodyTest`
  (`error_body_and_header_carry_the_request_id`), unit tests per class; through the stack
  `curl -H 'X-Request-Id: tracer-1' localhost:4300/api/playlists` answers with that header, and the nginx and php
  log lines carry it.
- [x] 1d. Thin path through Library — done: `make fixtures` = `flowkey:fake-source:seed ../fixtures/exportify-sample`
  (`ExportifyImporter` → `FakeSourceState` → `JsonFileFakeSourceStore`, `api/var/fake-source/state.json`) then
  `flowkey:index:refresh` (`RefreshIndex` through the bus → `PlaylistIndexSync::syncAll`, playlists only:
  name, snapshot, editable, items known, track count; Doctrine ORM with XML mapping, optimistic lock on `version`);
  `GET /api/playlists` (`DbalPlaylistsQuery`, by name ignoring case). Test first: `ListPlaylistsTest` red (no
  route, no table), then green. Proven: `make fixtures` → "The fake source holds the 12 playlists", "The index holds
  12 playlists"; a second run changes no version (`FixtureCommandsTest`).
- [x] 1e. Angular 22 in `web/` — done: `ng new` (zoneless, Vitest, no SSR, `--ai-config none`), angular-eslint with
  the typed rules, strict and strictTemplates stated in `tsconfig.json`, Stryker on plain Vitest with the Analog
  plugin (`web/tools/stryker/`), the dev server proxies `/api` to nginx. The picker (route `/`) lists the playlists
  with track count and "read-only", a hint when there are none, and the request id when loading fails. Proven:
  `playlist-picker.component.spec.ts` through the DOM with `HttpTestingController`; in the browser at
  http://localhost:4300 the picker shows the 12 sample playlists.
- [x] 1f. Gates — done: `make quality` = PHPStan max (no ignores, no baseline, no extensions), PHPUnit coverage +
  CRAP < 10 (`api/tools/crap-check.php`), Infection on the changed PHP files with MSI 100, `make fe-quality`
  (strict `ng build` + spec type check, `ng lint`, `ng test`, Stryker on the changed TS files, break 100),
  `make docs-check` (`tools/docs-check`: its own `node --test`, then every Mermaid block in `docs/` through
  `mermaid.parse` on jsdom; a broken block was checked to fail). Proven: all green, numbers below.
- [x] 1g. Docs — done: `docs/debugging.md` (request id with a sequence diagram, logs, Xdebug, reproducing),
  `docs/external/README.md` (the GHCR package), README "Run it", glossary terms (playlist reference, fake source,
  fixtures, refresh index, request id).

Results at the end of the slice: PHPUnit 94 tests, 337 assertions; CRAP all 91 methods below 10; Infection 288
mutants, MSI 100%; web 11 tests; Stryker 37 mutants, 100%; lint clean; Mermaid 8 diagrams in 10 files parse.

Decisions for slice 1:
1. **The php image was not built**: `docker/php/` is byte-for-byte another project's (same tag, `839b134215b3`), so its
   local image was tagged `ghcr.io/chrisdejager/flowkey-php:839b134215b3` instead of building another 630 MB
   (disk 94% full). The first push of `docker/php/` makes CI build and push the real flowkey tag.
2. **"Sync transport" = Messenger without routing**: an unrouted message is handled at once, in the same process,
   which is what the `sync://` transport does too, minus a second pass through the middleware (so the command log
   would show every command twice). One line in `messenger.yaml` to change.
3. **`Playlist::fromSource` takes the source's `trackCount`** (and `replacedBySource` `itemsKnown` + `trackCount`):
   the index needs the count also for playlists whose items it does not know. `PlaylistRepository::nextId()` hands
   out UUIDv7 ids. Program design updated.
4. **One `InvalidValue` exception** for every illegal value object in the Library domain instead of one class per
   value (`InvalidCamelotKey`, …): they are bugs or corrupt source data, never a refusal the UI handles. Later
   slices may add specific ones where an error code needs them.
5. **`MusicSource` has only `playlists()`** in this slice; items, Liked songs, insert and remove arrive with the
   slices that use them. `FakeMusicSource` reports `itemsKnown = true` for every fixture playlist.
6. **No lock in `JsonFileFakeSourceStore` yet**: seeding is its only writer now and the rename is atomic for readers.
   The lock belongs around a read-modify-write (load, change, save), which insert brings in slice 3.
7. **The fake source's ids**: a playlist's id is its CSV file name without `.csv`; a track's id is its Spotify URI
   without `spotify:track:`; the snapshot is the first 16 hex characters of a SHA-256 over the track ids, so the
   same export always gives the same state and a changed playlist gets a new snapshot.
8. **The picker lists all the DJ's playlists**, the read-only ones marked, because the API carries `editable`; slice 2
   decides whether a read-only playlist can be opened as source playlist. Sorted by name, case-insensitive.
9. **Dev logs at info without the `event`, `doctrine`, `messenger` and `deprecation` channels** (`docs/debugging.md`
   says how to get the SQL back). The vendor deprecation that would show (`Type::hasType`, from doctrine-bundle 3.3.2
   on DBAL 4.5) is not ours.
10. **Prettier dropped** from the Angular workspace (not in Gate 3's package list, no gate uses it);
    `typescript-eslint` 8.73.0 and npm `overrides` for `minimatch` and `qs` under Stryker so `npm audit` is clean.
