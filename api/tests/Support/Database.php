<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Infrastructure\SeededCurrentUser;
use Doctrine\DBAL\Connection;

/** DB isolation for integration, API and Behat tests: every test starts with an empty index; the seeded user stays. */
final class Database
{
    public static function empty(Connection $connection): void
    {
        $connection->executeStatement('TRUNCATE bpm_correction, label, label_playlist, playlist, playlist_item, liked_song, found_on, audio_features, source_reference, recording');
        $connection->executeStatement('DELETE FROM app_user WHERE id <> :seeded', ['seeded' => SeededCurrentUser::ID]);
    }
}
