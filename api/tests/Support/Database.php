<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;

/** DB isolation for integration, API and Behat tests: every test starts with an empty database and the test user. */
final class Database
{
    public static function empty(Connection $connection): void
    {
        $connection->executeStatement('TRUNCATE bpm_correction, label, label_playlist, playlist, playlist_item, playlist_other_entry, liked_song, found_on, audio_features,
            source_reference, recording, sync_run_playlist, sync_run, source_account, app_user, messenger_messages, cache_items, source_call');
        TestUser::insert($connection);
    }
}
