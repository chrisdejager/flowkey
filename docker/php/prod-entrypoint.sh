#!/bin/sh
# Start of the prod image (compose.preview.yml): migrate the database, seed the fake source from the fixtures the
# first time (its state lives in a volume, so her inserts and removes survive a redeploy), sync the index with it,
# then run the command. Idempotent: a redeploy runs only new migrations, and the sync changes nothing that is current.
set -eu
bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
if [ ! -f var/fake-source/state.json ]; then
    echo "prod-entrypoint: no fake source state yet, seeding it from the fixtures"
    bin/console flowkey:fake-source:seed ../fixtures/exportify-sample
fi
bin/console flowkey:index:refresh
exec docker-php-entrypoint "$@"
