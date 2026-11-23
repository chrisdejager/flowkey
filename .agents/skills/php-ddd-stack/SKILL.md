---
name: php-ddd-stack
description: Chris's default stack and conventions for PHP/Symfony web apps built with DDD — docker compose + Makefile, a php dev image built in CI (GHCR), framework-free domain, command API on Messenger, test pyramid (PHPUnit, a few readable Behat scenarios, fewer Playwright flows), request-id debugging and `make quality`. Frontend, database and write side are asked per project. Use when setting up, designing or building a Symfony/PHP backend for this user. Pairs with software-factory and code-quality.
---

# PHP / Symfony DDD Stack

Defaults. Deviate only with a stated reason.

## Ask per project

Numbered, at the start; record the answers in the project's AGENTS.md and don't reopen them: 1. frontend (none / Vue / Angular / …), 2. database (none yet / PostgreSQL / …), 3. write side (commands yet, or queries only).

## Environment

- docker compose + Makefile as the only interface; the host may have only Docker. nginx + PHP-FPM.
- Monorepo, directories named after what they deliver (`api/`, `web/`, later `admin/`, `worker/`).
- The php dev image is built in CI and pulled from GHCR (private), tagged by a hash of `docker/php/`. `make php-image` uses it if local, else pulls that exact tag, else builds locally. So a laptop never depends on CI, and a pulled image always matches the Dockerfile.
- `compose.yaml` and the Dockerfile know nothing about proxies or a particular sandbox; that belongs to the environment that needs it.
- How, and the files to reuse: [references/dev-image.md](references/dev-image.md).

## Database (if any)

- PostgreSQL: relational for connected data, `jsonb` only for truly flexible parts.
- Doctrine ORM for writes, XML mapping outside the domain; plain SQL for read models where simpler.
- Aggregate versions via Doctrine optimistic locking, not in domain methods.

## Backend

- `App\<Context>\{Domain,Application,Infrastructure,UI}`; `App\Shared` holds technical building blocks only. Name a context after the model, not one view of it.
- Domain is plain PHP (no Symfony, no Doctrine), enforced by an architecture test. Rules spanning aggregates live in a domain service.
- Queries: plain `GET` endpoint → query handler, no bus.
- Error codes in the UI layer: one exception → status + code map per context (tagged services).
- Responses combining contexts are composed in the UI layer; contexts don't depend on each other.

### Commands (if there is a write side)

- `POST /api/commands/<command-name>`, one endpoint per use case. Commands hold primitives, return `204`.
- Symfony Messenger (sync) behind an own `CommandBus` interface. Cross-cutting steps are explicit middleware in `messenger.yaml`, not Doctrine lifecycle hooks.
- Domain events recorded by aggregates and collected explicitly. Supporting contexts listen to the core; the core never calls them.
- One invokable controller per command; `#[MapRequestPayload]` into the command until API and command diverge.

## Tests — a pyramid

- **PHPUnit** for nearly everything, including API tests through the real container.
- **Behat**, few: only scenarios a non-technical person should read and confirm. English, reads like the spec, FriendsOfBehat SymfonyExtension in-process, one `api` suite.
- **Playwright**, fewer still, once there is a UI: a handful of critical flows.
- DB isolation: a small `TRUNCATE` hook, until the suite gets slow.
- Frontend: unit tests for pure logic and stores; component tests through the DOM for what the user does (TestBed, the real store, `HttpTestingController`). Client UUIDs, optimistic updates and rollback only when the product asks for it.

## Quality (see code-quality)

`make quality`: PHPStan at max level, PHPUnit coverage with CRAP per method, Infection on the changed code, the frontend gates (`make fe-quality`: strict `ng build`, `angular-eslint` with typed rules, Stryker on the changed files), and the Mermaid diagrams in `docs/` parsed by Mermaid itself (`make docs-check`). Coverage via Xdebug (`XDEBUG_MODE=coverage`), no extra extension. Stryker cannot go through `ng test`, so it drives plain Vitest with `@analogjs/vite-plugin-angular` (ahead-of-time compile: in JIT `viewChild()`/`input()` stay unset) and a setup that mirrors Angular's builder.

## Debuggability (set up early)

Request id per request in response headers, error bodies and every log line; Monolog to stderr; a command-logging middleware (name, payload, duration); Xdebug in trigger mode, on by default in dev; `docs/debugging.md`.
