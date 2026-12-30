<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeSourceStateTest extends TestCase
{
    #[Test]
    public function to_array_and_back_gives_the_same_state(): void
    {
        $state = self::state();

        self::assertSame(
            [
                'playlists' => [
                    ['id' => 'flowing_2025', 'name' => 'Flowing 2025', 'editable' => true, 'snapshot' => 's1', 'items' => [
                        ['track' => 't1', 'addedAt' => '2025-03-21T20:25:09+00:00', 'other' => null, 'by' => null],
                        ['track' => 't2', 'addedAt' => null, 'other' => null, 'by' => null],
                        ['track' => 'Intro.mp3', 'addedAt' => null, 'other' => 'local_file', 'by' => 'Someone'],
                        ['track' => 'Breathwork 12', 'addedAt' => null, 'other' => 'episode', 'by' => 'The Slow Show'],
                        ['track' => '', 'addedAt' => null, 'other' => 'unavailable', 'by' => null],
                    ]],
                    ['id' => 'afterglow', 'name' => 'Afterglow', 'editable' => false, 'snapshot' => 's2', 'items' => []],
                ],
                'tracks' => [
                    ['id' => 't1', 'title' => 'Warm Field', 'artists' => ['Ilse Dun'], 'durationMs' => 301000, 'isrc' => 'ZZFK2510002',
                        'released' => '2025-02', 'key' => '5A', 'bpm' => 100.88],
                    ['id' => 't2', 'title' => 'Unknown Signal', 'artists' => ['Bram Oost', 'Lune'], 'durationMs' => 1, 'isrc' => null,
                        'released' => null, 'key' => null, 'bpm' => null],
                ],
                'likedSongs' => [['track' => 't1', 'addedAt' => '2025-03-20T10:00:00+00:00', 'other' => null, 'by' => null]],
                'busyUntil' => null,
            ],
            $state->toArray(),
        );
        self::assertEquals($state, FakeSourceState::fromArray($state->toArray()));
    }

    #[Test]
    public function the_moment_it_is_busy_until_is_kept_through_every_change_and_read_back(): void
    {
        $busy = self::state()->withBusyUntil(new \DateTimeImmutable('2026-12-19T14:30:00+00:00'));
        $changed = $busy->withPlaylist(new FakePlaylist('afterglow', 'Afterglow', false, 's3', []));

        self::assertEquals(new \DateTimeImmutable('2026-12-19T14:30:00+00:00'), $changed->busyUntil);
        self::assertSame('s3', $changed->playlist('afterglow')->snapshot);
        self::assertSame('2026-12-19T14:30:00+00:00', $busy->toArray()['busyUntil']);
        self::assertEquals($busy, FakeSourceState::fromArray($busy->toArray()));
        self::assertEquals(self::state()->playlists, $busy->playlists);
        self::assertEquals(self::state()->likedSongs, $busy->withBusyUntil(null)->likedSongs);
        self::assertNull($busy->withBusyUntil(null)->busyUntil);
    }

    #[Test]
    public function a_state_saved_before_the_busy_mode_is_not_busy(): void
    {
        $data = self::state()->toArray();
        unset($data['busyUntil']);

        self::assertNull(FakeSourceState::fromArray($data)->busyUntil);
    }

    #[Test]
    public function an_item_saved_before_other_entries_had_a_kind_is_a_track_or_a_local_file(): void
    {
        $data = self::state()->toArray();
        $data['playlists'][0]['items'] = [['track' => 't1', 'addedAt' => null], ['track' => 't2', 'addedAt' => null, 'localFile' => false],
            ['track' => 'Intro.mp3', 'addedAt' => null, 'localFile' => true]];

        self::assertEquals([new FakeItem('t1'), new FakeItem('t2'), FakeItem::localFile('Intro.mp3')], FakeSourceState::fromArray($data)->playlists[0]->items);
    }

    #[Test]
    public function a_whole_bpm_read_back_from_json_is_a_float(): void
    {
        $data = self::state()->toArray();
        $data['tracks'][0]['bpm'] = 112;

        self::assertSame(112.0, FakeSourceState::fromArray($data)->tracks[0]->bpm);
    }

    #[Test]
    public function finds_a_playlist_and_a_track_by_id_or_names_the_missing_one(): void
    {
        self::assertSame('Afterglow', self::state()->playlist('afterglow')->name);
        self::assertSame('Unknown Signal', self::state()->track('t2')->title);

        try {
            self::state()->playlist('t1');
            self::fail('found a playlist that is not there');
        } catch (\RuntimeException $e) {
            self::assertSame('The fake source has no playlist "t1".', $e->getMessage());
        }
        $this->expectExceptionMessage('The fake source has no track "flowing_2025".');
        self::state()->track('flowing_2025');
    }

    #[Test]
    public function of_two_tracks_with_one_id_the_first_is_found(): void
    {
        $first = FakeSource::track('t1');

        self::assertSame($first, new FakeSourceState([], [$first, FakeSource::track('t1')])->track('t1'));
    }

    #[Test]
    public function a_playlist_it_does_not_have_cannot_be_replaced(): void
    {
        $this->expectExceptionMessage('The fake source has no playlist "new".');

        self::state()->withPlaylist(new FakePlaylist('new', 'New', true, 's1', []));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function corrupt(): iterable
    {
        $valid = self::state()->toArray();
        $with = static function (array $change) use ($valid): array {
            return array_replace_recursive($valid, $change);
        };

        yield 'not an object' => ['nonsense', 'playlists is missing'];
        yield 'no playlists' => [[], 'playlists is missing'];
        yield 'playlists not a list' => [['playlists' => ['a' => $valid['playlists'][0]]] + $valid, 'playlists is not a list'];
        yield 'playlists a string' => [['playlists' => 'a'] + $valid, 'playlists is not a list'];
        yield 'playlist not an object' => [['playlists' => ['a']] + $valid, 'id is missing'];
        yield 'name missing' => [['playlists' => [array_diff_key($valid['playlists'][0], ['name' => 0])]] + $valid, 'name is missing'];
        yield 'id not a string' => [$with(['playlists' => [['id' => 1]]]), 'id is not a string'];
        yield 'snapshot null' => [$with(['playlists' => [['snapshot' => null]]]), 'snapshot is not a string'];
        yield 'editable not a boolean' => [$with(['playlists' => [['editable' => 'true']]]), 'editable is not a boolean'];
        yield 'items a string' => [$with(['playlists' => [['items' => 't1']]]), 'items is not a list'];
        yield 'item track not a string' => [$with(['playlists' => [['items' => [['track' => 2]]]]]), 'track is not a string'];
        $legacy = $valid;
        $legacy['playlists'][0]['items'][0] = ['track' => 't1', 'addedAt' => null, 'localFile' => 'yes'];
        yield 'local file not a boolean' => [$legacy, 'localFile is not a boolean'];
        yield 'other entry of another kind' => [$with(['playlists' => [['items' => [['other' => 'video']]]]]), 'other is not a kind of entry: video'];
        yield 'other entry not a string' => [$with(['playlists' => [['items' => [['other' => 1]]]]]), 'other is not a string or null'];
        yield 'by not a string' => [$with(['playlists' => [['items' => [['by' => 1]]]]]), 'by is not a string or null'];
        yield 'added at not a string' => [$with(['likedSongs' => [['addedAt' => 1]]]), 'addedAt is not a string or null'];
        yield 'no tracks' => [array_diff_key($valid, ['tracks' => 0]), 'tracks is missing'];
        yield 'no liked songs' => [array_diff_key($valid, ['likedSongs' => 0]), 'likedSongs is missing'];
        yield 'busy until not a string' => [['busyUntil' => 1] + $valid, 'busyUntil is not a string or null'];
        yield 'busy until not a moment' => [['busyUntil' => 'soon'] + $valid, 'busyUntil is not a moment: soon'];
        yield 'artists not a list' => [$with(['tracks' => [['artists' => ['x' => 'Lune']]]]), 'artists is not a list'];
        yield 'artist not a string' => [$with(['tracks' => [['artists' => [1]]]]), 'artists holds a non-string'];
        yield 'duration a string' => [$with(['tracks' => [['durationMs' => '301000']]]), 'durationMs is not an integer'];
        yield 'duration a float' => [$with(['tracks' => [['durationMs' => 301000.0]]]), 'durationMs is not an integer'];
        yield 'bpm a string' => [$with(['tracks' => [['bpm' => '100.88']]]), 'bpm is not a number or null'];
        yield 'key a number' => [$with(['tracks' => [['key' => 5]]]), 'key is not a string or null'];
    }

    #[Test]
    #[DataProvider('corrupt')]
    public function anything_of_another_shape_is_refused_with_the_reason(mixed $data, string $reason): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage(\sprintf('The fake source state is corrupt (%s): run make fixtures.', $reason));

        FakeSourceState::fromArray($data);
    }

    private static function state(): FakeSourceState
    {
        return new FakeSourceState(
            [
                new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', [new FakeItem('t1', '2025-03-21T20:25:09+00:00'), new FakeItem('t2'),
                    FakeItem::localFile('Intro.mp3', 'Someone'), FakeItem::episode('Breathwork 12', 'The Slow Show'), FakeItem::unavailable()]),
                new FakePlaylist('afterglow', 'Afterglow', false, 's2', []),
            ],
            [
                new FakeTrack('t1', 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002', '2025-02', '5A', 100.88),
                new FakeTrack('t2', 'Unknown Signal', ['Bram Oost', 'Lune'], 1, null, null, null, null),
            ],
            [new FakeItem('t1', '2025-03-20T10:00:00+00:00')],
        );
    }
}
