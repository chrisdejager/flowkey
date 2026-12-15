<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Version20261215000001 on a database as phase 1 left it: the seeded user, her fake library and labels go, and so do
 * the recordings left without a reference; what another source holds stays.
 */
final class TestDataRemovalTest extends DatabaseTestCase
{
    private const string SEEDED = '019ab0c0-0000-7000-8000-000000000001';
    private const string FAKE_ONLY = '019ab0c0-3333-7000-8000-000000000001';
    private const string ALSO_ELSEWHERE = '019ab0c0-3333-7000-8000-000000000002';
    private const string PLAYLIST = '019ab0c0-5555-7000-8000-000000000001';
    private const string LABEL = '019ab0c0-2222-7000-8000-000000000001';

    protected function tearDown(): void
    {
        $this->migrate('latest');
        parent::tearDown();
    }

    #[Test]
    public function the_test_data_of_phase_1_is_gone_and_other_sources_stay(): void
    {
        $this->migrate('DoctrineMigrations\Version20261210000001');
        $this->givenPhase1TestData();

        $this->migrate('latest');

        $count = fn (string $table): mixed => $this->connection()->fetchOne("SELECT count(*) FROM {$table}");
        foreach (['app_user', 'playlist', 'playlist_item', 'liked_song', 'found_on', 'label', 'label_playlist', 'bpm_correction'] as $table) {
            self::assertSame(0, $count($table), $table);
        }
        self::assertSame([['source' => 'spotify', 'external_id' => 'sp-1']], $this->connection()->fetchAllAssociative('SELECT source, external_id FROM source_reference'));
        self::assertSame([self::ALSO_ELSEWHERE], $this->connection()->fetchFirstColumn('SELECT id FROM recording'));
        self::assertSame([self::ALSO_ELSEWHERE], $this->connection()->fetchFirstColumn('SELECT recording_id FROM audio_features'));
    }

    private function givenPhase1TestData(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM app_user');
        $connection->executeStatement('INSERT INTO app_user (id) VALUES (:id)', ['id' => self::SEEDED]);
        foreach ([self::FAKE_ONLY, self::ALSO_ELSEWHERE] as $recording) {
            $connection->executeStatement("INSERT INTO recording (id, title, artists, duration_ms) VALUES (:id, 'T', '{A}', 1000)", ['id' => $recording]);
            $connection->executeStatement("INSERT INTO audio_features (recording_id, status, key_origin, bpm_origin, fetched_at) VALUES (:id, 'not_found', 'fake', 'fake', now())", ['id' => $recording]);
            $connection->executeStatement('INSERT INTO found_on (user_id, recording_id, found_on) VALUES (:user, :id, now())', ['user' => self::SEEDED, 'id' => $recording]);
            $connection->executeStatement('INSERT INTO bpm_correction (user_id, recording_id, factor) VALUES (:user, :id, 2)', ['user' => self::SEEDED, 'id' => $recording]);
        }
        $connection->executeStatement("INSERT INTO source_reference (source, external_id, recording_id) VALUES ('fake', 'f-1', :a), ('fake', 'f-2', :b), ('spotify', 'sp-1', :b)",
            ['a' => self::FAKE_ONLY, 'b' => self::ALSO_ELSEWHERE]);
        $connection->executeStatement("INSERT INTO playlist (id, user_id, source, external_id, name, snapshot_id, editable, items_known, track_count) VALUES (:id, :user, 'fake', 'set', 'Set', 's', true, true, 2)",
            ['id' => self::PLAYLIST, 'user' => self::SEEDED]);
        $connection->executeStatement("INSERT INTO playlist_item (playlist_id, position, source, external_id) VALUES (:id, 0, 'fake', 'f-1'), (:id, 1, 'fake', 'f-2')", ['id' => self::PLAYLIST]);
        $connection->executeStatement("INSERT INTO liked_song (user_id, source, external_id) VALUES (:user, 'fake', 'f-1')", ['user' => self::SEEDED]);
        $connection->executeStatement("INSERT INTO label (id, user_id, name, sort_order) VALUES (:id, :user, 'Flowing', 0)", ['id' => self::LABEL, 'user' => self::SEEDED]);
        $connection->executeStatement('INSERT INTO label_playlist (label_id, playlist_id) VALUES (:label, :playlist)', ['label' => self::LABEL, 'playlist' => self::PLAYLIST]);
    }

    /** In a fresh kernel each time: Doctrine Migrations freezes a migration once it ran in a process. */
    private function migrate(string $version): void
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        self::assertNotNull(self::$kernel);
        $migrate = new CommandTester(new Application(self::$kernel)->find('doctrine:migrations:migrate'));
        self::assertSame(0, $migrate->execute(['version' => $version, '--allow-no-migration' => true], ['interactive' => false]), $migrate->getDisplay());
    }
}
