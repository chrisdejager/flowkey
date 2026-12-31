# Follow-up — pcntl in the php image

Log of a small follow-up to phase 2, approved by the maintainer on 2026-12-16 (`../00-status.md`, *Decisions*). It closes the
first known gap of slice 3 (`03-reading-in-steps.md`): without `pcntl` the worker's `messenger:consume` ignored
Docker's stop signal, so a deploy killed it after `stop_grace_period` (90 s) and its step went to the next worker only
after `redeliver_timeout` (5 minutes): a read paused for about 6.5 minutes. Built in the git worktree `../flowkey-slice`
on `followup/pcntl` (`docs/debugging.md`, *A slice in a git worktree*).

## What changed

- **`docker/php/Dockerfile`**: `pcntl` next to `pdo_pgsql` and `intl` in the `base` stage. The dev image and the prod
  image (`flowkey-prod-php`, `--target prod`) both build on `base`, so both have it; nothing else is installed (pcntl's
  source is in the php image). The dev image's tag changes with the Dockerfile (`docs/dev-image.md`).
- **`SystemSleeper`** (test first, `SystemSleeperTest`): with pcntl, Symfony Console turns on async signals, and a
  handled signal ends PHP's `sleep()` early (measured: `sleep(60)` returned after 3.0 s with 56 left). A deploy during a
  busy-wait would then ask Spotify again before its `Retry-After` and spend one of the three waits on it. It now sleeps
  with `time_sleep_until()`, which goes on after an interruption (measured: 4.000 s for a wait of 4 with a SIGTERM at
  1.5 s); a wait of 0 returns at once (`time_sleep_until` warns on a moment already past). The maintainer: fix it.
- **`stop_grace_period`** of the worker in `compose.deploy.yml`: 90 s → 120 s (below).
- Docs: `docs/architecture.md`, `docs/deploy.md`, `docs/debugging.md` (how a clean stop looks in the log), the worker
  comment in `compose.deploy.yml`, slice 3's known gap (closed), `../00-status.md`.

## The worker gets the signal

PHP is PID 1 in both workers: the dev worker has the image's entrypoint (`docker-php-entrypoint`, which `exec`s the
command) and `bin/console` (`#!/usr/bin/env php`, which `exec`s php); the prod worker sets the same entrypoint and skips
`prod-entrypoint.sh`. `cat /proc/1/cmdline` in each: `php bin/console messenger:consume library_reads --limit=1 -vv`
(dev), `php bin/console messenger:consume library_reads --time-limit=3600 --memory-limit=128M -v` (prod). As PID 1 a
process gets no default signal action, so before pcntl the stop signal did nothing at all. `docker stop` sends
**SIGQUIT**, the `php:8.5-fpm` image's `STOPSIGNAL` (for FPM's graceful stop); Messenger subscribes to SIGTERM, SIGINT,
SIGQUIT and SIGALRM alike (`ConsumeMessagesCommand::getSubscribedSignals`).

## Proof (2026-12-16)

The dev log leaves out the `messenger` channel (`config/packages/monolog.yaml`), so on the dev stack the proof is the
exit code and the time; Messenger's own lines come from the preview stack (prod image, `compose.deploy.yml`).

To keep a message in handling, a `psql` session held `LOCK TABLE sync_run IN ACCESS EXCLUSIVE MODE` for 20 s
(`select pg_sleep(20)`) while the worker started on a queued `ReadLibrary` (a fake login or "Refresh" with the worker
stopped); its step then blocks on its first read of `sync_run`.

Dev stack (`flowkey-slice`, dev image with pcntl):

```text
# idle, without pcntl (php -d disable_functions=pcntl_signal), docker stop -t 10
no pcntl: docker stop -t 10 took 10s   exit=137
# idle, with pcntl
pcntl: docker stop -t 10 took 1s       exit=0
# in handling: lock 18:01:26–18:01:46, worker started 18:01:27, message delivered
stop sent 18:01:32
stop returned 18:01:51 after 19s       exit=0
18:01:50.940 library_read.done (trigger refresh, playlists 158)
18:01:50.940 command handled ReadLibrary duration_ms 23311.9
sync_run: done|158|158
```

Preview stack (`flowkey-preview`, prod image built with `make preview-images`), `docker compose stop worker`
(`stop_grace_period` 90 s at the time):

```text
# idle
docker compose stop worker took 0s     exit=0
18:03:17.174 {"message":"Received signal 3.", … "channel":"messenger"}
18:03:17.174 {"message":"Stopping worker.", … "channel":"messenger"}
# in handling: lock 18:03:30–18:03:50, worker started 18:03:31
18:03:31.662 Received message App\Library\Application\Command\ReadLibrary
stop sent 18:03:36
18:03:50.480 Received signal 3.        (PHP runs the handler once the blocked query returns)
18:03:50.480 Stopping worker.
18:03:54.105 library_read.done (trigger first_login, playlists 158, seconds 4)
18:03:54.106 command handled ReadLibrary duration_ms 22444.7
18:03:54.106 ReadLibrary was handled successfully (acknowledging to transport).
stop returned after 18s                exit=0
# idle, docker kill -s TERM
18:04:05.243 Received signal 15.
18:04:05.243 Stopping worker.          exit=0
```

The worker finishes and acknowledges the message it is on, then stops; it takes no next one. The fake read is one
step, so no next step was queued here; on Spotify the next step is in `messenger_messages` and the new worker takes it
at once.

## Grace period: 120 s

A step lists the DJ's playlists, reads changed ones until its 60 s budget is spent (checked between playlists) and
finishes the playlist it is on; so a stop lands at most about 60 s plus one playlist before the step ends. 90 s covered
that with 30 s to spare, but not a step that also waits for a busy Spotify: `Retry-After`, usually up to 30 s (Spotify's
rate limit is over a 30 s window), at most 60 s at once, three times per call. 120 s covers the budget with one or two
usual waits. A step still running then (a long wait, or several) is killed as before pcntl and handed on after
`redeliver_timeout`, so the read still only pauses. The cost of the longer period is paid only when a step is running
at the stop: an idle worker stops at once, and a deploy waits at most 30 s longer for the worker. Not more: a step can
in theory run past 300 s (three 60 s waits on the listing alone), which no grace period should wait for.

## Assumptions

- The dev image was built here and not pulled: CI has not pushed the new tag yet. The sandbox's proxy answers `pecl`
  (HTTP/1.0) with `426 Upgrade Required`, so `make php-image` could not build the dev stage. It was built from a scratch
  copy of `docker/php/` whose `pecl install xdebug` read `xdebug-3.5.3.tgz` downloaded with curl (the version pecl
  picked); nothing of that is committed. CI builds the image from the Dockerfile as it is. The prod image needs no pecl
  and was built with `make preview-images` as usual.

## Also on this branch: the preview's greyed-rows playlist

A second follow-up from the maintainer on the same day (`../00-status.md`, *Decisions*; slice 8 log, *Known gaps*):
`fixtures/library-sample/extra-playlists.json` holds `Perjantaitanssit 26.9.2025`, six tracks of `12_9_2025.csv` with
a local file, an episode and a removed track between them; `flowkey:fake-source:seed` adds it after the import
(`ExtraPlaylists`, tests `ExtraPlaylistsTest`, `FixtureCommandsTest`). Checked on a fresh preview (`down --volumes`,
prod image): the entrypoint seeds 159 playlists, the first login reads them, and `GET /api/playlists/{id}` gives the set
read-only with 7 tracks (key and BPM from the sample) and its other entries at source positions 1 (`local_file`),
4 (`episode`) and 7 (`unavailable`). `make fixtures` on the dev stack: 159 playlists. Tests and `make e2e` keep the
fictional `exportify-sample`, so no count there changed. A preview whose fake source already has a state keeps it (the
entrypoint seeds only the first time): it gets the set after `compose-deploy remove` and a new deploy.

## Proof of the gates

On `4a8ddbf` in the worktree, the dev image built here (above):

- `make quality INFECTION_BASE=c1daff1`: PHPStan max no errors; PHPUnit 841 tests, 7635 assertions; CRAP all 640
  methods below 10; Infection on `SeedFakeSourceCommand`, `ExtraPlaylists`, `SystemSleeper`: 50 mutants, 50 killed,
  MSI 100 %; Behat 15 scenarios, 67 steps passed; `ng lint` clean, strict build, Vitest 33 files passed; Stryker: no
  changed TypeScript since `c1daff1`; Mermaid: 21 diagrams in 45 files parse.
- `make e2e`: 2 passed.
