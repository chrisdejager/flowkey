<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake\Sample;

use App\Library\Application\Port\OtherEntryKind;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Library\Infrastructure\Fake\Sample\SampleLibrary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The made-up library: light tests by decision (Chris, 2026-12-20), on its shape and its cases, not on its words. */
final class SampleLibraryTest extends TestCase
{
    private static ?FakeSourceState $library = null;

    private static function library(): FakeSourceState
    {
        return self::$library ??= SampleLibrary::madeUp();
    }

    #[Test]
    public function the_same_seed_makes_the_same_library_and_another_seed_another(): void
    {
        self::assertSame(self::library()->toArray(), SampleLibrary::build(SampleLibrary::SEED)->toArray());
        self::assertNotSame(self::library()->toArray()['tracks'], SampleLibrary::build(SampleLibrary::SEED + 1)->toArray()['tracks']);
    }

    #[Test]
    public function it_has_the_shape_of_a_djs_library(): void
    {
        $library = self::library();
        $byName = array_column(array_map(static fn (FakePlaylist $playlist): array => [$playlist->name, \count($playlist->items)], $library->playlists), 1, 0);

        self::assertCount(159, $library->playlists);
        self::assertCount(159, array_unique(array_map(static fn (FakePlaylist $playlist): string => $playlist->id, $library->playlists)));
        self::assertCount(13, array_filter($library->playlists, static fn (FakePlaylist $playlist): bool => !$playlist->editable));
        self::assertCount(300, $library->likedSongs);
        foreach (['10.1.2025', '17.1.2025', '11.4.2025', '5.9.2025', '12.9.2025', '19.9.2025', '23.1.2026'] as $set) {
            self::assertThat($byName[$set] ?? 0, self::logicalAnd(self::greaterThanOrEqual(30), self::lessThanOrEqual(75)), $set);
        }
        foreach (['Flowing', 'Staccato', 'Chaos', 'Lyrical', 'Stillness'] as $rhythm) {
            foreach (['2025', '2026'] as $year) {
                self::assertThat($byName["{$rhythm} {$year}"] ?? 0, self::logicalAnd(self::greaterThanOrEqual(40), self::lessThanOrEqual(170)), "{$rhythm} {$year}");
            }
        }
    }

    #[Test]
    public function every_entry_is_a_track_of_the_library_with_a_key_and_bpm_for_nearly_all(): void
    {
        $library = self::library();
        $items = [...$library->likedSongs, ...array_merge(...array_map(static fn (FakePlaylist $playlist): array => $playlist->items, $library->playlists))];
        foreach (array_filter($items, static fn (FakeItem $item): bool => null === $item->other) as $item) {
            self::assertTrue($library->hasTrack($item->track), $item->track);
        }
        $withoutKey = array_filter($library->tracks, static fn (FakeTrack $track): bool => null === $track->key);

        self::assertGreaterThan(1_500, \count($library->tracks));
        self::assertLessThan(0.06, \count($withoutKey) / \count($library->tracks));
    }

    /** Slice 8's greyed rows: a local file, an episode and a track Spotify removed, each between tracks of the cases set. */
    #[Test]
    public function the_greyed_rows_set_holds_the_three_other_entries_between_tracks_of_the_cases_set(): void
    {
        $library = self::library();
        $greyed = $library->playlist(SampleLibrary::GREYED_SET);
        $kinds = array_map(static fn (FakeItem $item): ?OtherEntryKind => $item->other, $greyed->items);
        $cases = array_map(static fn (FakeItem $item): string => $item->track, $library->playlist(SampleLibrary::CASES_SET)->items);

        self::assertSame('Perjantaitanssit 26.9.2025', $greyed->name);
        self::assertSame([1 => OtherEntryKind::LocalFile, 4 => OtherEntryKind::Episode, 7 => OtherEntryKind::Unavailable], array_filter($kinds));
        self::assertSame(\array_slice(array_values(array_unique($cases)), 0, 7), array_values(array_map(
            static fn (FakeItem $item): string => $item->track,
            array_diff_key($greyed->items, array_filter($kinds)),
        )));
    }

    #[Test]
    public function the_cases_set_holds_a_track_twice_and_a_second_id_of_a_recording(): void
    {
        $library = self::library();
        $ids = array_map(static fn (FakeItem $item): string => $item->track, $library->playlist(SampleLibrary::CASES_SET)->items);
        $isrcs = array_map(static fn (FakeTrack $track): ?string => $track->isrc, $library->tracks);

        self::assertCount(\count($ids) - 1, array_unique($ids), 'one track twice');
        self::assertCount(\count($isrcs) - 2, array_unique($isrcs), 'two recordings under a second id');
    }
}
