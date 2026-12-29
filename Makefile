.DEFAULT_GOAL := help
.PHONY: help setup up down sh logs psql php-image fixtures test phpunit behat phpstan coverage crap infection infection-all \
	quality audit db-migrate db-test-reset docs-check worker-logs analyser-image analyser-logs analyse fe-sh fe-test fe-build fe-lint fe-mutation fe-mutation-all fe-quality \
	preview-images preview e2e

# Containers run as the host user, so the files they create are yours.
export UID := $(shell id -u)
export GID := $(shell id -g)

# Settings for one machine, git-ignored (written by .claude/hooks/cloud-up.sh in a Claude cloud session): UID and GID
# to run the containers as another user, BUILD_CA_CERTS for the preview image builds (preview-images).
-include local.mk

# The php dev image is built in CI (.github/workflows/dev-image.yml) and tagged by a hash of docker/php/, so the
# tag always matches the Dockerfile on disk. compose.yaml reads PHP_IMAGE and PHP_IMAGE_TAG.
export PHP_IMAGE := ghcr.io/chrisdejager/flowkey-php
export PHP_IMAGE_TAG := $(shell sh docker/php-image-tag.sh)
ifeq ($(PHP_IMAGE_TAG),)
$(error docker/php-image-tag.sh printed no tag, see its message above)
endif

# Playwright's image (compose.e2e.yml) has the exact version of @playwright/test in web/package.json.
export PLAYWRIGHT_VERSION := $(shell sed -n 's/^ *"@playwright\/test": "\([0-9.]*\)".*/\1/p' web/package.json)

help: ## Show this list
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  %-16s %s\n", $$1, $$2}'

# Idempotent: on a fresh clone and after every pull (new packages, migrations, Dockerfile changes). Dependencies are
# installed in throw-away containers before the stack starts, so the dev server finds node_modules. web is stopped
# first: npm ci replaces node_modules and must not do that under a running dev server. The dev database is migrated
# (its data stays), the test database rebuilt. The fake source is seeded the first time only (no state yet), as a
# preview's first start does: after a pull her inserts and removes stay; make fixtures starts it over.
setup: php-image analyser-image ## Fresh clone or after a pull: get the php image, install dependencies, start, migrate both databases, seed the fake source once
	docker compose stop web
	docker compose run --rm --no-deps php composer install --no-interaction
	docker compose run --rm --no-deps web npm ci --no-audit --no-fund
	docker compose run --rm --no-deps -w /tools/docs-check web npm ci --no-audit --no-fund
	docker compose up -d --wait
	@$(MAKE) --no-print-directory db-migrate db-test-reset
	@test -f api/var/fake-source/state.json || $(MAKE) --no-print-directory fixtures

# --wait: returns once every container runs and db passes its healthcheck, so a command right after up (a migration,
# a test) does not hit a database that is still starting.
up: php-image analyser-image ## Start all containers, wait until the database and the dev server are ready
	docker compose up -d --wait
	@echo "Flowkey: http://localhost:$${FLOWKEY_WEB_PORT:-4300}"

# Uses the image if it is local, else pulls exactly this tag from GHCR (needs a login: the package is private), else
# builds it here. A changed docker/php/ gives a new tag, so it is never stale.
php-image: ## Get the php dev image for the current docker/php/: local, else pull from GHCR, else build
	@docker image inspect $(PHP_IMAGE):$(PHP_IMAGE_TAG) > /dev/null 2>&1 \
		|| docker pull $(PHP_IMAGE):$(PHP_IMAGE_TAG) \
		|| { echo "Could not pull $(PHP_IMAGE):$(PHP_IMAGE_TAG) (not built by CI yet, or no GHCR login): building it here."; docker compose build php; }

# Built here every time, from the layer cache when nothing changed, so it always matches docker/analyser/; with the
# CA bundle of BUILD_CA_CERTS (below) behind a TLS-intercepting proxy, as pip needs it. compose.yaml only names it.
analyser-image: ## Build the analyser image (docker/analyser) for the dev stack
	docker buildx build docker/analyser $(BUILD_SECRETS) --load --quiet -t flowkey-analyser:local > /dev/null

down: ## Stop all containers
	docker compose down

sh: ## Shell in the php container
	docker compose exec php bash

logs: ## Follow the logs of all containers (JSON lines from Symfony, access lines with request_id from nginx)
	docker compose logs -f

psql: ## psql on the dev database
	docker compose exec db psql -U flowkey flowkey

# Starts the fake source over (var/fake-source/state.json, and every user, index and read of the fake source) with the
# made-up library (App\Library\Infrastructure\Fake\Sample), then reads it for Test DJ right away, in the foreground, so
# "Log in" on the login screen lands in a library that is ready. "Refresh" in the header reads it again.
fixtures: ## Start the fake source over: the made-up library, already read for Test DJ (her changes, labels and reads go)
	docker compose exec php bin/console flowkey:fake-source:seed
	docker compose exec php bin/console flowkey:fake-source:read-for-test-dj

worker-logs: ## Follow the worker's log: the library reads (docs/debugging.md)
	docker compose logs -f worker

analyser-logs: ## Follow the analyser's log: one line per analysis, with its X-Request-Id (docs/debugging.md)
	docker compose logs -f analyser

# One recording of the library through the key/BPM source deezer_preview (Deezer and the analyser), each step logged,
# nothing stored. Calls Deezer for real: the one command that does (docs/debugging.md).
analyse: ## Look up one recording's key and BPM from its Deezer preview, e.g. make analyse ISRC=GBDUW0000059 or TRACK="Daft Punk - One More Time"
	docker compose exec -e FLOWKEY_AUDIO_SOURCES=deezer_preview php bin/console flowkey:audio:analyse $(if $(TRACK),'$(subst ','\'',$(value TRACK))',$(ISRC))

test: phpunit behat fe-test ## Run all tests (backend PHPUnit and Behat, frontend Vitest)

phpunit: ## Run PHPUnit (unit, integration against the test database, API through the kernel)
	docker compose exec php vendor/bin/phpunit

# The few scenarios she reads (api/features/, the spec's wording), in-process through the kernel on the test database.
behat: ## Run the Behat scenarios (api/features/)
	docker compose exec php vendor/bin/behat --strict --no-snippets

phpstan: ## Static analysis (PHPStan at max level)
	docker compose exec php vendor/bin/phpstan analyse --memory-limit=512M --no-progress

# 512M: writing the HTML report outgrew PHP's default 128M after every test had passed (phase 3, ~1,200 tests).
coverage: ## PHPUnit with coverage: HTML in api/var/coverage/html, plus the reports make crap and make infection read
	docker compose exec -e XDEBUG_MODE=coverage php php -d memory_limit=512M vendor/bin/phpunit \
		--coverage-html var/coverage/html --coverage-crap4j var/coverage/crap4j.xml \
		--coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml \
		--coverage-text --only-summary-for-coverage-text

crap: coverage ## Fail when any method has a CRAP score of 10 or more
	docker compose exec php php tools/crap-check.php var/coverage/crap4j.xml

# What make infection and make fe-mutation compare against: only files changed since this ref are mutated. The
# default HEAD means the work not yet committed: run make quality before committing a step. A slice with several
# commits passes the commit it started from: make quality INFECTION_BASE=<commit>. infection-all and
# fe-mutation-all mutate everything; nobody needs them for a slice (Chris, 2026-11-23: changed files only).
INFECTION_BASE ?= HEAD

# Infection reuses the coverage of make coverage instead of running PHPUnit itself. Make builds a prerequisite once
# per run, so make quality runs PHPUnit with coverage once for crap and infection. --ignore-msi-with-no-mutations: a
# change with nothing to mutate (an interface) is not a 0% MSI failure. 512M: with every mutant of api/src
# (make infection-all) its clean-up of var/infection/tmp ran out of PHP's default 128M after the report.
INFECTION := docker compose exec php php -d memory_limit=512M vendor/bin/infection --threads=max --no-progress \
	--coverage=var/coverage --skip-initial-tests --ignore-msi-with-no-mutations

# The changed files are found with git on the host: the php container has no git and only sees api/. Changed = added
# or modified since the merge base with INFECTION_BASE (committed or not), plus new files git does not track yet.
# --with-uncovered --min-msi=100: changed code must be covered by PHPUnit too, so a new file without a test fails.
# Left out as in infection.json5: Kernel.php and the made-up library's generator (Fake/Sample: light tests by decision).
infection: coverage ## Mutation testing on the PHP files changed since INFECTION_BASE (default: uncommitted): every mutant must be killed
	@files=$$( { git diff --name-only --diff-filter=AM $$(git merge-base $(INFECTION_BASE) HEAD) -- api/src; \
		git ls-files --others --exclude-standard -- api/src; } | grep '\.php$$' | grep -v -e '^api/src/Kernel\.php$$' -e '^api/src/Library/Infrastructure/Fake/Sample/' \
		| sed 's|^api/||' | sort -u ); \
	if [ -z "$$files" ]; then echo "No changed PHP files in api/src since $(INFECTION_BASE): nothing to mutate."; exit 0; fi; \
	echo "Mutating the files changed since $(INFECTION_BASE):"; echo "$$files" | sed 's/^/  /'; \
	$(INFECTION) --with-uncovered --min-msi=100 --filter="$$(echo $$files | tr ' ' ',')"

infection-all: coverage ## Mutation testing on all of api/src (run now and then; report in api/var/infection)
	$(INFECTION)

# Mermaid's own parser (tools/docs-check, a small Node package), run in the web container, which mounts tools/ and
# docs/ (read-only).
docs-check: ## Check that every Mermaid diagram in docs/ parses with Mermaid's own parser
	docker compose run --rm --no-deps -w /tools/docs-check web sh -c "node --test --test-reporter=dot && node check.mjs /docs"

# Cheapest first; make stops at the first red gate.
quality: phpstan crap infection behat fe-quality docs-check ## Every quality gate: backend (PHPStan max, CRAP < 10, MSI 100 on changed files, Behat), frontend (fe-quality), Mermaid parses

# Not part of quality: it needs the internet and can turn red without a change of ours. Reads only the lock files, so
# it runs in throw-away containers and needs no running stack. Both always run, so one report shows everything.
audit: php-image ## Known security advisories in the locked backend and frontend dependencies (needs internet)
	@status=0; \
	docker compose run --rm --no-deps php composer audit --locked || status=1; \
	docker compose run --rm --no-deps web npm audit || status=1; \
	exit $$status

db-migrate: ## Run the database migrations (dev database)
	docker compose exec php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

db-test-reset: ## Recreate the test database from the migrations
	docker compose exec php bin/console doctrine:database:drop --env=test --force --if-exists
	docker compose exec php bin/console doctrine:database:create --env=test
	docker compose exec php bin/console doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration

fe-sh: ## Shell in the web container
	docker compose exec web sh

fe-test: ## Run the frontend unit and component tests (Vitest, once)
	docker compose exec web npx ng test --watch=false

# strict and strictTemplates are stated in tsconfig.json, so a changed default cannot switch them off. ng build does
# not compile the specs, so tsc type-checks those separately.
fe-build: ## Strict production build of the frontend, plus a type check of the specs and the e2e tests
	docker compose exec web npx ng build
	docker compose exec web npx tsc -p tsconfig.spec.json --noEmit
	docker compose exec web npx tsc -p tsconfig.e2e.json --noEmit

fe-lint: ## Lint the frontend (angular-eslint, typed rules: recommendedTypeChecked + stylisticTypeChecked)
	docker compose exec web npx ng lint

# Two levels (code-quality; Chris, 2026-12-14, as in taskmaster). Logic, a .ts without a template (the stores,
# the api client, rules): mutated whole, every mutant killed (stryker.config.mjs, break 100). Screen components, a
# .ts with template: or templateUrl:: reported only (stryker.screens.config.mjs, no break), and fe-mutation
# mutates only their changed lines. Both run incrementally (web/reports/*-incremental.json); STRYKER_ARGS=--force
# reruns every mutant. tools/fe-mutation.sh runs on the host, the web container has no git.
STRYKER_ARGS ?=

# Same rule as make infection: the TypeScript files in web/src added or modified since the merge base with
# INFECTION_BASE (committed or not) plus untracked new files; specs, their *.testing.ts helpers and main.ts excluded.
fe-mutation: ## Mutation testing (Stryker) on the frontend changed since INFECTION_BASE: logic files 100%, changed lines of screen components reported
	@tools/fe-mutation.sh changed $(INFECTION_BASE) $(STRYKER_ARGS)

fe-mutation-all: ## Mutation testing on all of web/src, same two levels, whole files (STRYKER_ARGS=--force: no incremental reuse)
	@tools/fe-mutation.sh all $(STRYKER_ARGS)

fe-quality: fe-build fe-lint fe-test fe-mutation ## The frontend gates: strict build, typed lint, tests, mutation testing on the changed code

# The preview build (compose.deploy.yml): the images the server runs, built here with the tag `local` (CI tags them
# with the commit, .github/workflows/prod-images.yml). It runs as its own compose project next to the dev stack, on
# http://localhost:$FLOWKEY_PREVIEW_PORT (default 8090). Stop it with `docker compose -p flowkey-preview down`.
# docs/deploy.md.
PREVIEW := docker compose -f compose.deploy.yml -f compose.e2e.yml

# Behind a TLS-intercepting proxy, BUILD_CA_CERTS is a CA bundle (the usual roots plus the proxy's): the builds pass it
# as the optional secret ca-certificates, which composer install and npm ci in the Dockerfiles then trust. Unset (a
# laptop, CI): no secret, and the builds are what they always were.
comma := ,
BUILD_SECRETS := $(if $(BUILD_CA_CERTS),--secret id=ca-certificates$(comma)src=$(BUILD_CA_CERTS))

preview-images: ## Build the preview images (php prod stage, nginx with the built app, the analyser) with the tag `local`
	docker buildx build docker/php --target prod --build-context app=. $(BUILD_SECRETS) --load -t ghcr.io/chrisdejager/flowkey-prod-php:local
	docker buildx build docker/nginx --build-context app=. $(BUILD_SECRETS) --load -t ghcr.io/chrisdejager/flowkey-prod-nginx:local
	docker buildx build docker/analyser $(BUILD_SECRETS) --load -t ghcr.io/chrisdejager/flowkey-prod-analyser:local

preview: preview-images ## Build and start the preview build locally (keeps its data), on FLOWKEY_PREVIEW_PORT (8090)
	$(PREVIEW) up -d --wait
	@echo "Flowkey preview: http://localhost:$${FLOWKEY_PREVIEW_PORT:-8090}"

# Every run starts from an empty preview (its volumes removed: no user, no index) and the fake source reset to the
# fixtures, so the first flow logs in for the first time and watches the picker fill while the worker reads (paced
# at a call a second, FAKE_SOURCE_CALL_INTERVAL_MS), and the insert flow finds the fixture state. E2E_ARGS goes to
# Playwright, e.g. make e2e E2E_ARGS='--grep insert'.
e2e: preview-images ## End-to-end tests (Playwright, Chromium) against the local preview build, from an empty preview and the fixture state
	$(PREVIEW) down --volumes
	FAKE_SOURCE_CALL_INTERVAL_MS=1000 $(PREVIEW) up -d --wait
	$(PREVIEW) exec php bin/console flowkey:fake-source:seed ../fixtures/exportify-sample
	$(PREVIEW) run --rm e2e npx playwright test $(E2E_ARGS)
