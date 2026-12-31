# Follow-up F8–F9 — the demo

An addition to phase 2, *Resume here* item 3: a public demo at `demo-flowkey.example.com`. It runs on fakes with
the made-up library from F7, is deployed from the latest release tag and goes back to the seeded state every night.
The maintainer, 2026-12-19: "demo-flowkey", the latest release tag, one shared demo; semver from `v0.1.0`, the first release
once the made-up library is in. `flowkey.example.com` (`main`) stays for invitees. Short plan, then autopilot;
built on the session branch after F7.

## Product

1. **Anyone can try Flowkey** at `https://demo-flowkey.example.com`. The login screen offers the demo login as on
   a preview: one click and you are "Test DJ" in the made-up library, already read. Everything works as it does on a
   preview: picking a track, suggestions, labels, insert and remove, the player bar (on the fake player).
2. **One shared demo.** Every visitor is the same Test DJ, so one visitor sees what another changed. That is
   accepted (2026-12-19).
3. **It goes back every night**, at 04:00 Finnish time: the made-up library as it was seeded, no labels, the read
   finished. A visitor who has the demo open at that moment is logged out and logs in again.
4. **The banner says it is the demo:** "**Demo** — a made-up library. Everything you change goes back every night."
   The previews keep their banner as it is.
5. **The demo runs the latest release.** A release is a tag `vX.Y.Z` (semver, the first one `v0.1.0`). Its page on
   GitHub lists the pull requests merged since the previous release. A push to `main` does not change the demo.

## Architecture

- **The instance** is a compose-deploy environment with no git branch behind it: "branch" `demo`, label
  `demo-flowkey`. compose-deploy's environment hostname pattern then serves it at `demo-flowkey.example.com`, with
  the same certificate and the same host nginx block as `flowkey.example.com`. compose-deploy needs no change for
  this. An environment is dumped before each deploy and never pruned. Its settings file `flowkey--demo.env` holds
  `FLOWKEY_DEMO=true`, `FLOWKEY_COOKIE_SECURE=true` and a fixed `APP_SECRET`, so a redeploy does not log visitors out.
  `FLOWKEY_SOURCE` stays unset: the demo runs on fakes. Rule: **no git branch is named `demo`**, because a pull request
  from it would deploy over the demo.
- **Reset**: a console command `flowkey:demo:reset` that chains the pieces that already exist, in this order:
  1. `FakeDataPurge`: users who only logged in on fakes, with all their rows (labels included), the fake references,
     and recordings no source knows any more.
  2. The seed of the made-up library. It starts the fake source over (F7).
  3. The read for Test DJ, a recorded, finished read (F7).

  It refuses to run on any source other than `fake`. It runs locally too, for a check by hand. Next to the purge in
  `App\Shared\Infrastructure\FakeData`.
- **Every night**: `symfony/scheduler` 8.1, a **new dependency** (2026-12-21). It is **the one way Flowkey
  runs scheduled tasks**, and the demo reset is the first. Later tasks come in the same way: phase 3's nightly sync
  dispatches `ReadLibrary` from a schedule, `main` only. One schedule, `demo`,
  with one recurring message, `ResetDemo`, at `0 4 * * *` Europe/Helsinki; its handler runs the reset. The schedule is
  empty unless `FLOWKEY_DEMO=true`, so `main` and the previews never reset. The worker consumes it next to its reads
  (`messenger:consume library_reads scheduler_demo`). There is one worker, so a reset never runs at the same time as a
  read. The schedule is stateful (a cache pool), so a run missed while the worker restarts runs when it starts again.
  Each instance turns tasks on through its environment, and the schedule's tests show which run where.
  Alternatives considered:
  - A cron line on the host: app-specific config on the server, against compose-deploy's rule that apps configure
    nothing there except their config directory, and it runs beside the worker's reads.
  - supercronic in the php image, as a `cron` service: an extra container on every instance (`compose.deploy.yml` is
    shared), and whether a task runs on an instance would be decided inside each command.
  - A service that sleeps until 04:00: it runs at the same time as the worker's reads.
- **Banner**: `GET /api/me` gets `demo` (true when `FLOWKEY_DEMO=true`); the frontend shows the demo text from item 4
  when it is true and the test-data text otherwise.
- **Release**: `.github/workflows/release.yml`, on a push of a tag `v*.*.*`:
  1. **The images must already exist.** The tagged commit's images must be in GHCR already, built by `prod-images.yml`
     on `main` or on a pull request (`docker buildx imagetools inspect …:<sha>`). Otherwise the job fails with "tag a
     commit whose prod images are built". Nothing is built, so a release costs a minute of Actions time, not a build.
  2. **A GitHub release** for the tag with generated notes (`generate_release_notes`), unless that tag already has a
     release (one made in GitHub's UI).
  3. **Deploy**: `compose-deploy deploy flowkey demo <sha>` over ssh, with that commit's `compose.deploy.yml`, using
     the same `PREVIEW_SSH_*` variables and secret as the previews. This is about ten lines inline, like
     compose-deploy's `examples/ci-inline.yml`. The reusable workflow can't be used here: it takes the branch from the
     event, which for a tag is the tag name, so every release would become a preview of its own.

  Tags come from the maintainer: `git tag v0.1.0 <sha>` and `git push origin v0.1.0`.
- **Docs** in the same slices:
  - `deploy.md`: the demo instance, its settings file, the release, the reset.
  - `debugging.md`: running the reset by hand, and its log line.
  - `architecture.md`: the demo and the schedule in the deploy diagram and the worker.
  - `glossary.md`: *demo*, *release*.
  - README: a link to the demo.

## Tests (no call to Spotify)

- **PHPUnit, the reset**: after Test DJ inserted, removed and labelled, a reset gives the fake source and the
  library of a fresh seed, with no labels and a finished read. It refuses off fakes. It is idempotent: two resets in a
  row give the same state.
- **PHPUnit, the schedule** (light, the maintainer on fake code): empty without `FLOWKEY_DEMO`, one `ResetDemo` at `0 4 * * *`
  Europe/Helsinki with it.
- **PHPUnit, a read queued for Test DJ before a reset**: dropped as `library_read.gone` once the reset has removed
  its run, as the worker already does for a deleted read; it does not bring the old state back.
- **API test**: `GET /api/me` answers `demo: true` with `FLOWKEY_DEMO=true`, `false` without.
- **Component test**: the demo banner text with `demo`, the test-data text without. Stryker covers it.
- **`make e2e`**: unchanged.
- **By hand**: `make preview` with `FLOWKEY_DEMO=true`. Log in, insert, label, run `flowkey:demo:reset`, log in again,
  and see the seeded library. Screenshots go in the slice log.
- **The release workflow** has no automated test. It is proven by the first tag, `v0.1.0`: the release page and the
  demo URL.

## Slices

- **F8. Demo instance with a nightly reset** (depends on: F7). With `FLOWKEY_DEMO=true` the app shows the demo banner
  and goes back to the seeded library every night; `flowkey:demo:reset` does it by hand. `compose.deploy.yml` (the
  worker consumes the schedule), `deploy.md`.
- **F9. Release and deploy of the demo** (depends on: F8). A pushed tag `vX.Y.Z` makes a GitHub release and deploys
  the demo at that commit.
- **Then the maintainer, once**:
  1. `printf 'demo demo-flowkey\n' >> /var/apps/deploy-config/flowkey/environments`.
  2. `flowkey--demo.env` (`deploy.md`).
  3. Check that DNS and the certificate cover `demo-flowkey.example.com`.
  4. Push the tag `v0.1.0` on `main` after F8–F9 are merged.

## Least confident

1. A compose-deploy environment with no git branch behind it (`demo`). This works because the server does not check
   branches. The catch is the rule above: no git branch may be named `demo`.
2. The schedule's state across a deploy: the cache pool lives in the worker container, which a deploy replaces. A
   deploy at 04:00 could then skip that night's reset; the next night resets as usual.
3. A tag pushed right after a merge, before `prod-images.yml` has built that commit, fails the release. Re-run the job
   once the images exist.

## Open for the maintainer

1. **Basic auth.** compose-deploy has one `htpasswd` per repo, so the demo would ask for the previews' password too.
   - **(a), recommended:** remove the `htpasswd`. The demo, `main` and the previews are then all public. The previews
     run on fakes like the demo, and `main` has the Spotify login and the tester list. This also closes the open
     question on basic auth.
   - **(b):** an `htpasswd` per environment in compose-deploy (a change there, a v2.x release). The demo and `main` are
     public, the previews stay behind the password.
2. The reset at 04:00 Finnish time.

## Not in these slices

- Version tags on the images (`flowkey-prod-php:v0.1.0`) for self-hosters, and the version shown in the app (item 4,
  open source).
- A demo per visitor.
- Removing old images from GHCR.
