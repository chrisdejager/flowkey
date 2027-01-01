# Follow-up slice O1 — Licence and source link

Log of slice O1, the plan [10-followup-open-source.md](../10-followup-open-source.md) (approved by the maintainer on
2026-12-21, built in autopilot). Why: Flowkey goes public under AGPL-3.0, and the AGPL's section 13 asks every server
that runs it to offer its users the source of the version it runs. Built in the git worktree `../flowkey-slice` on
`slice/o1-licence`, from `eefa5a4`.

## What changed

- **Licence**:
  - `LICENSE`: the AGPL-3.0 text, verbatim from `https://www.gnu.org/licenses/agpl-3.0.txt` (sha256
    `0d96a4ff68ad6d4b6f1f30f713b18d5184912ba8dd389f86aa7710db079abcb0`, 661 lines). How it was checked: below.
  - SPDX id `AGPL-3.0-only` in `api/composer.json` (was `proprietary`) and `web/package.json` (still `"private": true`,
    so it is never published to npm); `web/package-lock.json` carries it in its root entry (`npm install
    --package-lock-only`). `composer.lock` does not hold the licence, so it is unchanged.
  - README: a *Licence* section (copyright the maintainer, AGPL-3.0-only, what it asks of whoever runs a changed
    Flowkey, the source link, a commercial licence on request, no pull requests for now).
  - `CONTRIBUTING.md`: no pull requests from others for now (the copyright stays theirs, so they alone can license all of
    it), issues welcome, a CLA first if that changes. No licence header per file.
- **`GET /api/about`** (`Shared\UI\Http\AboutController`): `{sourceUrl, commit}` from `FLOWKEY_SOURCE_URL` (default
  `https://github.com/chrisdejager/flowkey`) and `FLOWKEY_COMMIT` (default `local`), both in `api/.env`, wired in
  `services.yaml`. Open without a login: `PUBLIC_ACCESS` for `^/api/about$` in `security.yaml`, and
  `LoginRequiredTest` lists it with the login's three routes.
- **`compose.deploy.yml`**: php and the worker (`*php-environment`) get `FLOWKEY_COMMIT: ${DEPLOY_SHA:-local}` and
  `FLOWKEY_SOURCE_URL: ${FLOWKEY_SOURCE_URL:-https://github.com/chrisdejager/flowkey}`. `compose.yaml` (dev) is
  unchanged: the defaults of `api/.env` apply there.
- **Web**:
  - `about/source-link.ts`: the URL rule, `sourceLink(about)`: `<sourceUrl>/tree/<commit>`, or `<sourceUrl>` for
    `local`; a trailing slash of the URL is left out.
  - `about/source-footer.component.ts` (`app-source-footer`): loads `GET /api/about` once (`FlowkeyApi.about()`) and
    shows a `<footer>` with one `.muted.sub` link "Source code" (`target="_blank" rel="noopener"`); nothing until it
    is known or when the request failed.
  - `App`: `<app-source-footer />` last, outside the `@if (!screen().bare)` blocks, so the login screen has it too.
- **Docs**: `design.md` (the footer's row, and *Layout*), `architecture.md` (the endpoint, the 401 rule's exception,
  `Shared`'s row in the domain map), `deploy.md` (*What runs*: the source link and its two settings), `glossary.md`
  (*Source link*, so it is not taken for a music source).

## Decisions

- **`Shared\UI`, no domain or application layer.** The source link is a fact about the running build, not about any
  context's model: two settings handed straight to JSON. It is not about the user, so not `Account` next to
  `GET /api/me`; a new context for one controller would be ceremony. `Shared` is the technical context, and its UI layer
  already holds the HTTP-level parts (`JsonOnlySubscriber`, `ApiExceptionSubscriber`); the controller sits in
  `UI/Http`, as the other contexts' controllers do. The architecture test stays green.
- **The footer loads its own data**, in its constructor, not through a store: one request per page load, read by
  nothing else. A failure is swallowed (no footer, no global error): the link is an offer, not something the DJ needs to
  work, and the page should not show an error for it.
- **The footer comes last, after the player bar.** The player bar is sticky at the bottom; the footer sits under it
  in the page flow, so it shows at the end of a page and never covers the controls. `main + app-player-bar` stays as
  `App`'s tests expect.
- **`FLOWKEY_SOURCE_URL` in `environment:` with a default, set in the repo's one `.env`**, as
  `SPOTIFY_READ_CEILING` is: then a fork with plain `docker compose` sets it in its `.env` (O2's self-hosting docs).
  In an instance file it has no effect, as `environment:` overrides `env_file`; `deploy.md` says so.
- **The worker gets both variables too**: it shares `*php-environment`. Harmless, and one block stays one block.
- **A release tag works as the commit.** With `DEPLOY_SHA=v0.2.0` (O2's self-hosting), the link is
  `<sourceUrl>/tree/v0.2.0`, which GitHub resolves; the spec covers it.
- **No escaping of the commit.** It comes from trusted configuration (a sha or a tag); `encodeURIComponent` would
  break a tag with a slash.
- **The README asks for a commercial licence through the maintainer's GitHub profile.** The repository has no contact address
  of theirs, and I did not want to put one in without asking.

## How `LICENSE` was checked

1. Downloaded with curl from `https://www.gnu.org/licenses/agpl-3.0.txt` (through the session's
   proxy most fetches from gnu.org were reset; one went through) and copied byte for byte: sha256 `0d96a4ff…abcb0`, ASCII, 661 lines.
2. Against the SPDX license-list-data text (`text/AGPL-3.0-only.txt`, other line breaks): split into words, the two
   are the same 5,535 words except three URLs, `https://` at gnu.org and `http://` at SPDX (`fsf.org`, twice
   `gnu.org/licenses`).
3. Against two projects that ship it verbatim (Nextcloud's `COPYING`, Mastodon's `LICENSE`, both sha256
   `57c8ff33…99d6`): byte for byte the same except those three `http://` → `https://` lines, which gnu.org changed in
   its copy after 2007.

To check it again by hand: `curl -s https://www.gnu.org/licenses/agpl-3.0.txt | sha256sum` should print the sha above.

## Tests

- API (`tests/Api/Shared/AboutTest.php`): without a session `GET /api/about` answers the default repository and
  `local`; with `FLOWKEY_COMMIT` and `FLOWKEY_SOURCE_URL` set it answers those. `LoginRequiredTest` keeps checking
  every other route.
- Web, logic (`about/source-link.spec.ts`): the commit, `local`, a release tag, trailing slashes. Stryker: 8 of 8
  killed; `flowkey-api.ts` 66 of 66.
- Web, components (`app.spec.ts`, through `App` with the real router and `HttpTestingController`): the login screen's
  footer links `/tree/<commit>` in a new tab with `rel="noopener"`; after login on `/` the footer is the last element,
  after the player bar, and links the bare repository for `local`; a failed `/api/about` shows no footer.
- `make e2e`: unchanged (the link adds no flow).

## Deviations from Gate 3

- None in substance. Added beyond the plan's list: the glossary term *Source link*, and the trailing-slash rule in
  `sourceLink` (cheap robustness for a fork's setting).

## Noticed, not changed

- The player bar is a `<footer>` too (`PlayerBarComponent`), so a screen with both now has two `contentinfo`
  landmarks. The player bar is a control bar rather than a page footer; making it a `<section aria-label="Player">`
  would leave one, but it touches its tests and styles, so it is outside this slice.

## Proof

- Fast checks: `AboutTest` + `LoginRequiredTest` + architecture test green; `make phpstan` no errors; Infection on the
  changed PHP: 3 of 3 killed (MSI 100%); `make fe-test` 470 passed; `make fe-build` and `make fe-lint` clean;
  `make fe-mutation`: logic 100% (`source-link.ts` 8/8, `flowkey-api.ts` 66/66), screens reported
  (`source-footer.component.ts` 2/2, the changed lines of `app.ts` none); `make docs-check`: 21 diagrams parse.
- Full run on `8923751` (base `claude/modest-davinci-uerrrt`): `make quality` green: PHPStan max no errors, PHPUnit
  1050 tests (11,932 assertions), CRAP all 801 methods below 10, Infection MSI 100%, Behat 15 scenarios (67 steps),
  `make fe-quality` (strict build, lint, Vitest 470, Stryker logic 74/74, screens 2/2), Mermaid 21 diagrams parse.
  `make test` green (the same counts). `make e2e`: 3 passed. Reported, not failing: none.
