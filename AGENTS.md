# Flowkey — agent instructions

These rules apply to every agent and every person working on this repo.

Flowkey helps an Ecstatic Dance DJ build sets: from a Spotify playlist the DJ picks a track and gets matching tracks by
harmonic key and BPM, sees which earlier sets a track was in, and inserts tracks straight into the playlist.

## How we work

- This project follows **way-of-working**: one skill that says which of the other skills applies when (features,
  every code change, tests, structure, docs, debugging). Running docker in Claude cloud sessions:
  **claude-cloud-docker**. These skills and software-factory's subagent roles (`slice-builder`, `reviewer`) come
  from [chrisdejager/skills](https://github.com/chrisdejager/skills) and are installed per user, not kept in this
  repo; agents that don't load skills read them there. `.claude/settings.json` has two SessionStart hooks: one updates
  an installed copy to the latest release, because a cloud environment's setup script is cached; the other,
  `.claude/hooks/cloud-up.sh`, runs only in a Claude cloud session and starts docker there, so the make commands below
  work as they are (`docs/debugging.md`, *Claude cloud sessions*).
- **Commands the skills leave to the project.** Tests: `make test` (narrowest: `make phpunit`, `make fe-test`, or
  the tool with a filter inside the container). Quality gates: `make quality`, which includes the docs check
  (`make docs-check`). End-to-end: `make e2e`, when a change touches a flow. Mutation testing on changed code compares
  with `INFECTION_BASE` (default `HEAD`: uncommitted changes); a slice passes its base branch:
  `make quality INFECTION_BASE=origin/<base>`.
- **Quality gates run locally and in CI.** Run them locally before a push; `quality.yml` runs every test and gate on
  every pull request (since 2026-12-23: the repository is public, so its Actions minutes are free; from 2026-12-01 the
  gates ran locally only, as the private repository's minutes had run out). By hand (Actions → quality → Run
  workflow) with `full=true` it mutates all unit-tested code, e.g. at the end of a phase.
- Pull requests: the label `preview` gives one a preview; its link is the commit status `deploy`, not something to write
  in the body.
- Spec: `docs/spec.md`. Roadmap and phases: `docs/roadmap.md`. Plans and progress: `docs/plans/<phase>/`,
  finished ones in `docs/plans/archive/` (frozen: read them only for why something is as it is). At the
  start of a session, read `00-status.md` of the current phase and continue from there. Current phase:
  `docs/plans/phase-3-key-bpm/`.
- Current architecture (after a phase is done): `docs/architecture.md`. Debugging: `docs/debugging.md`. Installing on a
  server: `docs/deploy.md`. Visual design (tokens, components): `docs/design.md`. Domain terms:
  `docs/glossary.md`. Updating packages and `make audit`: `docs/dependencies.md`. The php dev image from CI:
  `docs/dev-image.md`.

## Project rules

- **English in the repo**: docs, file names, code, Gherkin, UI text.

## Stack (decided, don't reopen)

- Backend: Symfony 8.1 on PHP 8.5-FPM (`api/`). Frontend: Angular 22 (`web/`). Database: PostgreSQL 18.
- **Environment.** Everything runs through docker compose + the Makefile; `make help` lists the commands. nginx +
  PHP-FPM. The php dev image is built in CI and pulled from GHCR, tagged by a hash of `docker/php/`; `make php-image`
  uses it if local, else pulls that exact tag, else builds locally (`docs/dev-image.md`). `compose.yaml` and the
  Dockerfile know nothing about proxies or a particular sandbox.
- **Backend layout.** `App\<Context>\{Domain,Application,Infrastructure,UI}`; `App\Shared` holds technical building
  blocks only. The architecture test enforces a domain without Symfony or Doctrine.
- **Persistence.** Doctrine ORM for writes, XML mapping outside the domain; plain SQL for read models where simpler.
  Relational for connected data, `jsonb` only for truly flexible parts. Aggregate versions via Doctrine optimistic
  locking.
- **Command API.** `POST /api/commands/<command-name>`, one endpoint per use case; commands hold primitives and return
  `204`. Symfony Messenger on the **sync** transport, behind our own `CommandBus` interface: interactive actions
  (insert, remove) answer synchronously, because the DJ checks the result in Spotify right away. Cross-cutting steps
  are explicit middleware in `messenger.yaml`, not Doctrine lifecycle hooks. One invokable controller per command,
  `#[MapRequestPayload]` into the command until API and command diverge. Domain events are collected explicitly
  after the handler.
- **Queries.** A plain `GET` endpoint → query handler, no bus.
- **Errors.** One exception → status + code map per context (tagged services) in the UI layer.
- **Background playlist sync** (library reads): one message, `ReadLibrary`, on Messenger's async Doctrine transport,
  run by a `worker` container (`messenger:consume`); every other command stays on the sync transport
  (2026-12-15, phase 2 Gate 2: reads start when the DJ asks, within seconds).
- **Scheduled tasks**: symfony/scheduler, the one way Flowkey runs them, consumed by the same `worker`
  (`messenger:consume library_reads scheduler_<name> …`); each instance turns its tasks on through its environment (the
  schedule `demo` is empty unless `FLOWKEY_DEMO=true`, `nightly` unless `FLOWKEY_NIGHTLY_READ=true`). No cron, on the host or in a container (2026-12-21).
- **Tests.** PHPUnit for nearly everything, including API tests through the real container. Behat (English,
  FriendsOfBehat SymfonyExtension in-process, one `api` suite) for the few scenarios the DJ reads. Playwright for a
  handful of critical flows. DB isolation: a small `TRUNCATE` hook. Frontend: Vitest unit tests for the store and
  rules; component tests through the DOM with TestBed, the real store and `HttpTestingController`. Client UUIDs,
  optimistic updates and rollback only when the product asks for it.
- **Quality gates** (`make quality`): PHPStan at max level, PHPUnit coverage with CRAP per method (Xdebug,
  `XDEBUG_MODE=coverage`) and 100% of the lines of `api/src` run by a test (left out only in `api/phpunit.dist.xml`),
  Infection on the changed code, `make fe-quality` (strict `ng build`, `angular-eslint` with typed rules, 100% of
  the lines of `web/src` run by a Vitest test (left out only in `web/tools/coverage-check.mjs`), Stryker on the changed
  logic, incremental), `make docs-check`. Mutation testing covers only code that unit tests cover and runs
  only unit tests, every such mutant killed; screen components are not mutated (2026-12-30;
  `docs/debugging.md`, *Tests and gates*). Stryker cannot go through `ng test`, so it
  drives plain Vitest with `@analogjs/vite-plugin-angular` (ahead-of-time compile: in JIT `viewChild()`/`input()`
  stay unset) and a setup that mirrors Angular's builder.
- **Debugging.** Monolog to stderr with the request id on every line; a command-logging middleware (name, payload,
  duration); Xdebug in trigger mode, on by default in dev (`docs/debugging.md`).
- **Diagrams.** Mermaid, in the docs as text; `make docs-check` parses every diagram with Mermaid's own parser.

## Domain constraints (decided, details in `docs/spec.md`)

- **Source-independent model.** A *recording* is the track itself; it has a *source reference* per music source
  (v1: Spotify only). Key, BPM and matching belong to the recording; playlists, playback and playlist changes belong
  to a source and go through one adapter per source. Spotify ids never leak into the core model.
- **A playlist only holds tracks that have a reference in its own source.**
- **Playlist changes are targeted**: insert one track at a position, remove one track or move one track
  (2026-12-30), with the snapshot id. Never replace a whole playlist — it would wipe the DJ's mix transitions in Spotify.
- **Playback is a remote control of the DJ's Spotify app that reads Spotify's player only at their moments**: once when
  the window gets focus back, once when a track runs out on the bar's clock (plus at most one follow-up a few seconds
  later when Spotify did not name
  another track yet), and their devices when the DJ opens the device menu. Never on
  a repeating timer, never in the background.
- **Tests never call Spotify or a key/BPM provider.** They use fakes behind the same interfaces. Phase 1 runs fully
  offline on fakes and fixtures.
