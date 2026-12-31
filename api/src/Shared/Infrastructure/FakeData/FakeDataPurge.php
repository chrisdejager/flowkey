<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\FakeData;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Removes everything of the fake source from the database, so the fixtures never mix with the DJ's real library: the
 * users who only ever logged in on fakes with all their rows, every row of source `fake`, and the recordings (with
 * their key/BPM) that no source knows any more. Idempotent: a second run finds nothing. Run on every start that is not
 * on fakes (docker/php/prod-entrypoint.sh → PurgeFakeDataCommand). It crosses the contexts on purpose, as plain SQL
 * over the tables: it is an operation on the database, not a use case.
 */
final readonly class FakeDataPurge
{
    private const string SOURCE = 'fake';

    public function __construct(private Connection $connection)
    {
    }

    public function run(): FakeDataPurged
    {
        return $this->connection->transactional(function (Connection $db): FakeDataPurged {
            $users = $db->fetchFirstColumn(
                'SELECT user_id FROM source_account GROUP BY user_id HAVING bool_and(source = :fake)',
                ['fake' => self::SOURCE],
            );
            $mine = ['users' => $users];
            $types = ['users' => ArrayParameterType::STRING];
            // label_playlist, playlist_item and playlist_other_entry go with their label or playlist (ON DELETE CASCADE).
            foreach (['sync_run', 'label', 'bpm_correction', 'found_on', 'liked_song', 'playlist', 'source_account'] as $table) {
                $db->executeStatement("DELETE FROM {$table} WHERE user_id IN (:users)", $mine, $types);
            }
            $removedUsers = $db->executeStatement('DELETE FROM app_user WHERE id IN (:users)', $mine, $types);

            $fake = ['fake' => self::SOURCE];
            foreach (['liked_song', 'playlist', 'playlist_item', 'source_account'] as $table) {
                $db->executeStatement("DELETE FROM {$table} WHERE source = :fake", $fake);
            }
            $references = $db->executeStatement('DELETE FROM source_reference WHERE source = :fake', $fake);

            $orphan = 'recording_id NOT IN (SELECT recording_id FROM source_reference)';
            foreach (['audio_features', 'found_on', 'bpm_correction'] as $table) {
                $db->executeStatement("DELETE FROM {$table} WHERE {$orphan}");
            }
            $recordings = $db->executeStatement('DELETE FROM recording WHERE id NOT IN (SELECT recording_id FROM source_reference)');

            return new FakeDataPurged((int) $removedUsers, (int) $references, (int) $recordings);
        });
    }
}
