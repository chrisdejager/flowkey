# Flowkey — agent instructions

These rules apply to every agent and every person working on this repo.

Flowkey helps an Ecstatic Dance DJ build sets: from a Spotify playlist she picks a track and gets matching tracks by
harmonic key and BPM, sees which earlier sets a track was in, and inserts tracks straight into the playlist.

## How we work

- Features go through the **software-factory** workflow. Every code change follows **code-quality**. Stack
  conventions: **php-ddd-stack**. Running docker in Claude cloud sessions: **claude-cloud-docker**. These skills
  and software-factory's subagent roles (`slice-builder`, `reviewer`) come from
  [chrisdejager/skills](https://github.com/chrisdejager/skills) and are installed per user, not kept in this repo;
  agents that don't load skills read them there. The SessionStart hook in `.claude/settings.json` updates an
  installed copy to the latest release, because a cloud environment's setup script is cached.
- **Quality gates run locally, not in CI** (2026-12-01: the free Actions minutes ran out). `quality.yml` is a manual
  run only (Actions → quality → Run workflow), e.g. at the end of a phase with `full=true`. When more people work on
  the project, bring CI back on pull requests: a self-hosted runner, or a public repo (free minutes).
- Branches: `<plan>/<NN>-<slice-name>` (e.g. `phase-1-interaction/01-tracer`), one per pull request, merged with a
  merge commit; `harness/<topic>` for changes to the way of working; `deps/<topic>` for a package update outside a
  plan. Details: software-factory, *Branches*.
- Pull requests: when creating one, start its body with `Preview: https://flowkey--<branch>-preview.chrisdejager.nl`
  (branch lowercased, every run of other characters one `-`: `phase-1-interaction/13-x` →
  `phase-1-interaction-13-x`).
- Token budget: show only the command output you need (failures, warnings, counts), read docs by section, batch
  calls. Details: software-factory, *Token budget*.
- Spec: `docs/spec.md`. Roadmap and phases: `docs/roadmap.md`. Plans and progress: `docs/plans/<phase>/`. At the
  start of a session, read `00-status.md` of the current phase and continue from there. Current phase:
  `docs/plans/phase-1-interaction/`.
- Current architecture (after a phase is done): `docs/architecture.md`. Debugging: `docs/debugging.md`. Deploy (branch previews): `docs/deploy.md`. Visual design (tokens, components): `docs/design.md`. Domain terms:
  `docs/glossary.md`. Updating packages and `make audit`: `docs/dependencies.md`.

## Project rules

- **English in the repo**: docs, file names, code, Gherkin, UI text.
- **Minimal dependencies.** If it's ~30 lines, write it yourself, unless the package is the de-facto standard.
  Justify every new package in one line in the plan.
- **Explicit over magic.** Prefer what is visible in config and can be stepped through in a debugger over hidden
  framework or ORM hooks.
- **Framework at the edges only.** Domain and application code are plain PHP / TypeScript.
- **Domain boundaries** are checked before an architecture is approved: core / supporting / generic, dependencies
  point towards the core, technical concerns stay out of the core model.
- **Debuggability is a design requirement**: request ids, structured logs, a debugger without rebuild, production
  problems reproducible locally, `docs/debugging.md`.
- **Docs follow the code.** Architecture and program-design docs contain Mermaid diagrams, kept up to date in the same
  edit as the text, and a code change updates the docs that describe it in the same commit. `make docs-check` (part of
  `make quality`) parses every diagram with Mermaid's own parser.
- **No generated agent-instruction files** from recipes or generators (Symfony's `AGENTS.md`, Angular's AI config).
  This file is the only one.

## Stack (decided, don't reopen)

- Backend: Symfony 8.1 on PHP 8.5-FPM, DDD with a command API (`api/`).
- Frontend: Angular 22 (`web/`).
- Database: PostgreSQL 18.
- Write side: yes. Commands via Symfony Messenger on the **sync** transport, behind our own `CommandBus` interface.
  Interactive actions (insert, remove) answer synchronously: the DJ checks the result in Spotify right away.
- Background playlist sync: a console command started by cron (a scheduler container), not Messenger async — until
  resume/retry needs prove otherwise.
- Everything runs through docker compose; `make help` lists the commands.

## Domain constraints (decided, details in `docs/spec.md`)

- **Source-independent model.** A *recording* is the track itself; it has a *source reference* per music source
  (v1: Spotify only). Key, BPM and matching belong to the recording; playlists, playback and playlist changes belong
  to a source and go through one adapter per source. Spotify ids never leak into the core model.
- **A playlist only holds tracks that have a reference in its own source.**
- **Playlist changes are targeted**: insert one track at a position or remove one track, with the snapshot id. Never
  replace a whole playlist — it would wipe the DJ's mix transitions in Spotify.
- **Playback is a one-way remote control** of her Spotify app; the app never polls player state.
- **Tests never call Spotify or a key/BPM provider.** They use fakes behind the same interfaces. Phase 1 runs fully
  offline on fakes and fixtures.
