<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * flowkey:fake-data:purge (FakeDataPurge), as every start off fakes runs it: what the fake source brought goes, the
 * DJ's real library stays, and a second run removes nothing.
 */
final class FakeDataPurgeTest extends DatabaseTestCase
{
    private const string FAKE_DJ = '019ab0c0-7777-7000-8000-000000000001';
    private const string REAL_DJ = '019ab0c0-7777-7000-8000-000000000002';
    private const string FAKE_ONLY = '019ab0c0-3333-7000-8000-000000000001';
    private const string ALSO_ELSEWHERE = '019ab0c0-3333-7000-8000-000000000002';
    private const string FAKE_SET = '019ab0c0-5555-7000-8000-000000000001';
    private const string REAL_SET = '019ab0c0-5555-7000-8000-000000000002';
    private const string DJ_FAKE_SET = '019ab0c0-5555-7000-8000-000000000003';
    private const string FAKE_LABEL = '019ab0c0-2222-7000-8000-000000000001';
    private const string REAL_LABEL = '019ab0c0-2222-7000-8000-000000000002';

    #[Test]
    public function the_fake_data_goes_the_djs_real_library_stays_and_a_second_run_is_a_no_op(): void
    {
        $this->givenFakeAndRealData();

        self::assertSame('Fake data purged: 1 users, 2 source references, 1 recordings.', $this->purge());

        $db = $this->connection();
        self::assertSame([TestUser::ID, self::REAL_DJ], $db->fetchFirstColumn('SELECT id FROM app_user ORDER BY id'));
        self::assertSame([['user_id' => self::REAL_DJ, 'source' => 'spotify']], $db->fetchAllAssociative('SELECT user_id, source FROM source_account'));
        self::assertSame([self::REAL_SET], $db->fetchFirstColumn('SELECT id FROM playlist'));
        self::assertSame(['sp-1'], $db->fetchFirstColumn('SELECT external_id FROM playlist_item'));
        self::assertSame(['sp-1'], $db->fetchFirstColumn('SELECT external_id FROM liked_song'));
        self::assertSame([self::REAL_LABEL], $db->fetchFirstColumn('SELECT id FROM label'));
        self::assertSame([self::REAL_SET], $db->fetchFirstColumn('SELECT playlist_id FROM label_playlist'));
        self::assertSame([], $db->fetchFirstColumn('SELECT id FROM sync_run'));
        self::assertSame([['source' => 'spotify', 'external_id' => 'sp-1']], $db->fetchAllAssociative('SELECT source, external_id FROM source_reference'));
        self::assertSame([self::ALSO_ELSEWHERE], $db->fetchFirstColumn('SELECT id FROM recording'));
        self::assertSame([self::ALSO_ELSEWHERE], $db->fetchFirstColumn('SELECT recording_id FROM audio_features'));
        self::assertSame([self::REAL_DJ], $db->fetchFirstColumn('SELECT user_id FROM found_on'));
        self::assertSame([self::REAL_DJ], $db->fetchFirstColumn('SELECT user_id FROM bpm_correction'));

        self::assertSame('Fake data purged: 0 users, 0 source references, 0 recordings.', $this->purge());
        self::assertSame([TestUser::ID, self::REAL_DJ], $db->fetchFirstColumn('SELECT id FROM app_user ORDER BY id'));
        self::assertSame([self::ALSO_ELSEWHERE], $db->fetchFirstColumn('SELECT id FROM recording'));
    }

    private function purge(): string
    {
        $tester = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('flowkey:fake-data:purge'));
        self::assertSame(0, $tester->execute([]));

        return trim($tester->getDisplay());
    }

    /**
     * The fake DJ only ever logged in on fakes; the real DJ has a Spotify account and, from an earlier test, a fake one
     * with a fake playlist. One recording is known only to the fake source, one to Spotify too.
     */
    private function givenFakeAndRealData(): void
    {
        $db = $this->connection();
        foreach ([self::FAKE_DJ => 'Test DJ', self::REAL_DJ => 'Real DJ'] as $user => $name) {
            $db->executeStatement('INSERT INTO app_user (id, display_name) VALUES (:id, :name)', ['id' => $user, 'name' => $name]);
        }
        // The tokens are sealed bytes the purge never reads.
        $db->executeStatement("INSERT INTO source_account (user_id, source, external_id, access_token, refresh_token, access_token_expires_at)
            SELECT user_id::uuid, source, external_id, '\\x00', '\\x00', now()
            FROM (VALUES (:fake, 'fake', 'fake-dj'), (:real, 'spotify', 'real-dj'), (:real, 'fake', 'real-dj-on-fakes')) AS a (user_id, source, external_id)",
            ['fake' => self::FAKE_DJ, 'real' => self::REAL_DJ]);
        $db->executeStatement("INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at, finished_at) VALUES ('019ab0c0-8888-7000-8000-000000000001', :user, 'first_login', 'done', now(), now(), now())",
            ['user' => self::FAKE_DJ]);

        foreach ([self::FAKE_ONLY, self::ALSO_ELSEWHERE] as $recording) {
            $db->executeStatement("INSERT INTO recording (id, title, artists, duration_ms) VALUES (:id, 'T', '{A}', 1000)", ['id' => $recording]);
            $db->executeStatement("INSERT INTO audio_features (recording_id, status, key_origin, bpm_origin, fetched_at) VALUES (:id, 'not_found', 'fake', 'fake', now())", ['id' => $recording]);
            $db->executeStatement('INSERT INTO found_on (user_id, recording_id, found_on) VALUES (:user, :id, now())', ['user' => self::FAKE_DJ, 'id' => $recording]);
            $db->executeStatement('INSERT INTO bpm_correction (user_id, recording_id, factor) VALUES (:user, :id, 2)', ['user' => self::FAKE_DJ, 'id' => $recording]);
        }
        $db->executeStatement('INSERT INTO found_on (user_id, recording_id, found_on) VALUES (:user, :id, now())', ['user' => self::REAL_DJ, 'id' => self::ALSO_ELSEWHERE]);
        $db->executeStatement('INSERT INTO bpm_correction (user_id, recording_id, factor) VALUES (:user, :id, 0.5)', ['user' => self::REAL_DJ, 'id' => self::ALSO_ELSEWHERE]);
        $db->executeStatement("INSERT INTO source_reference (source, external_id, recording_id) VALUES ('fake', 'f-1', :a), ('fake', 'f-2', :b), ('spotify', 'sp-1', :b)",
            ['a' => self::FAKE_ONLY, 'b' => self::ALSO_ELSEWHERE]);

        $playlist = "INSERT INTO playlist (id, user_id, source, external_id, name, snapshot_id, editable, items_known, track_count) VALUES (:id, :user, :source, :id, 'Set', 's', true, true, 1)";
        $db->executeStatement($playlist, ['id' => self::FAKE_SET, 'user' => self::FAKE_DJ, 'source' => 'fake']);
        $db->executeStatement($playlist, ['id' => self::DJ_FAKE_SET, 'user' => self::REAL_DJ, 'source' => 'fake']);
        $db->executeStatement($playlist, ['id' => self::REAL_SET, 'user' => self::REAL_DJ, 'source' => 'spotify']);
        $db->executeStatement("INSERT INTO playlist_item (playlist_id, position, source, external_id) VALUES (:fake, 0, 'fake', 'f-1'), (:fake, 1, 'fake', 'f-2'), (:theirs, 0, 'fake', 'f-2'), (:real, 0, 'spotify', 'sp-1')",
            ['fake' => self::FAKE_SET, 'theirs' => self::DJ_FAKE_SET, 'real' => self::REAL_SET]);
        $db->executeStatement("INSERT INTO liked_song (user_id, source, external_id) VALUES (:fake, 'fake', 'f-1'), (:real, 'fake', 'f-2'), (:real, 'spotify', 'sp-1')",
            ['fake' => self::FAKE_DJ, 'real' => self::REAL_DJ]);

        $db->executeStatement("INSERT INTO label (id, user_id, name, sort_order) VALUES (:fake, :fakeDj, 'Flowing', 0), (:real, :realDj, 'Stilte', 0)",
            ['fake' => self::FAKE_LABEL, 'fakeDj' => self::FAKE_DJ, 'real' => self::REAL_LABEL, 'realDj' => self::REAL_DJ]);
        $db->executeStatement('INSERT INTO label_playlist (label_id, playlist_id) VALUES (:fake, :fakeSet), (:real, :realSet), (:real, :djFakeSet)',
            ['fake' => self::FAKE_LABEL, 'fakeSet' => self::FAKE_SET, 'real' => self::REAL_LABEL, 'realSet' => self::REAL_SET, 'djFakeSet' => self::DJ_FAKE_SET]);
    }
}
