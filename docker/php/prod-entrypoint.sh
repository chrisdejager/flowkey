#!/bin/sh
# Start of the prod image (compose.deploy.yml): migrate the database and, on the fake source (FLOWKEY_SOURCE=fake,
# previews and the local preview), seed it from the fixtures the first time (its state lives in a volume, so her
# inserts and removes survive a redeploy), then run the command. Her library is read by the worker after she logs in,
# not here. Idempotent: a redeploy runs only new migrations.
set -eu
if [ -z "${APP_SECRET:-}" ]; then
    # It signs the remember-me cookie. On Spotify it must come from the server's .env (docs/deploy.md), or every
    # deploy would log her out; on the fake source a new one per start is fine.
    if [ "${FLOWKEY_SOURCE:-fake}" != "fake" ]; then
        echo "prod-entrypoint: APP_SECRET is not set (docs/deploy.md)" >&2
        exit 1
    fi
    APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')
    export APP_SECRET
fi
bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
if [ "${FLOWKEY_SOURCE:-fake}" = "fake" ] && [ ! -f var/fake-source/state.json ]; then
    echo "prod-entrypoint: no fake source state yet, seeding it from the fixtures"
    bin/console flowkey:fake-source:seed ../fixtures/library-sample
fi
exec docker-php-entrypoint "$@"
