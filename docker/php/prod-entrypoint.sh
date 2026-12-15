#!/bin/sh
# Start of the prod image (compose.deploy.yml): migrate the database and, on the fake source (FLOWKEY_SOURCE=fake,
# previews and the local preview), seed it from the fixtures the first time (its state lives in a volume, so her
# inserts and removes survive a redeploy), on any other source purge the fake data, then run the command. Her library is read by the worker after she logs in,
# not here. Idempotent: a redeploy runs only new migrations.
set -eu
if [ -z "${APP_SECRET:-}" ]; then
    # It signs the remember-me cookie. Off fakes it must come from the instance's own settings file on the server
    # (docs/deploy.md), or every deploy would log her out; on the fake source a new one per start is fine.
    if [ "${FLOWKEY_SOURCE:-fake}" != "fake" ]; then
        echo "prod-entrypoint: APP_SECRET is not set (the instance settings file, docs/deploy.md)" >&2
        exit 1
    fi
    APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')
    export APP_SECRET
fi
bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
if [ "${FLOWKEY_SOURCE:-fake}" = "fake" ]; then
    if [ ! -f var/fake-source/state.json ]; then
        echo "prod-entrypoint: no fake source state yet, seeding it from the fixtures"
        bin/console flowkey:fake-source:seed ../fixtures/library-sample
    fi
else
    # Off fakes the fixtures must never mix with her library: whatever the fake source left goes, every start
    # (a no-op once it is gone).
    bin/console flowkey:fake-data:purge
fi
exec docker-php-entrypoint "$@"
