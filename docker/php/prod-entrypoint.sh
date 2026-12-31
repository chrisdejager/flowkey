#!/bin/sh
# Start of the prod image (compose.deploy.yml): migrate the database and, on the fake source (FLOWKEY_SOURCE=fake,
# previews and the local prod build), seed it with the made-up library the first time and read that for Test DJ, so the
# demo login lands in a library that is ready (its state lives in a volume, so the DJ's inserts and removes survive a
# redeploy), on any other source purge the fake data, then run the command. Every later read of the DJ's library is the
# worker's. Idempotent: a redeploy runs only new migrations.
set -eu
if [ -z "${APP_SECRET:-}" ]; then
    # It signs the remember-me cookie. Off fakes it must come from the instance's own settings file on the server
    # (docs/deploy.md), or every deploy would log the DJ out; on the fake source a new one per start is fine.
    if [ "${FLOWKEY_SOURCE:-fake}" != "fake" ]; then
        echo "prod-entrypoint: APP_SECRET is not set (the instance settings file, docs/deploy.md)" >&2
        exit 1
    fi
    APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')
    export APP_SECRET
fi
if [ "${FLOWKEY_SOURCE:-fake}" != "fake" ]; then
    # Off fakes these come from the instance's settings file too (docs/deploy.md). Without them api/.env's fixed key for
    # the fake source would seal the DJ's real tokens, and the login could not reach Spotify.
    for name in TOKEN_ENCRYPTION_KEYS TOKEN_ENCRYPTION_CURRENT_KEY_ID SPOTIFY_CLIENT_ID SPOTIFY_REDIRECT_URI; do
        if [ -z "$(printenv "$name" || true)" ]; then
            echo "prod-entrypoint: $name is not set (the instance settings file, docs/deploy.md)" >&2
            exit 1
        fi
    done
fi
bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
if [ "${FLOWKEY_SOURCE:-fake}" = "fake" ]; then
    if [ ! -f var/fake-source/state.json ]; then
        echo "prod-entrypoint: no fake source state yet, seeding the made-up library and reading it for Test DJ"
        bin/console flowkey:fake-source:seed
        # Not fatal: php has no restart policy, and a preview that stays down helps nobody. Without a finished read
        # the DJ's first (demo) login reads the library, as the command's own error says.
        bin/console flowkey:fake-source:read-for-test-dj \
            || echo "prod-entrypoint: reading the made-up library for Test DJ failed; the demo login reads it" >&2
    fi
else
    # Off fakes the fixtures must never mix with the DJ's library: whatever the fake source left goes, every start
    # (a no-op once it is gone).
    bin/console flowkey:fake-data:purge
fi
exec docker-php-entrypoint "$@"
