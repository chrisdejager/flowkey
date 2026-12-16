<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\ExtraPlaylists;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExtraPlaylistsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/extra-playlists-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        rmdir($this->directory);
    }

    #[Test]
    public function without_the_file_the_import_stays_as_it_is(): void
    {
        $state = self::imported();

        self::assertSame($state, new ExtraPlaylists()->addTo($state, $this->directory));
    }

    #[Test]
    public function its_playlists_come_after_the_imported_ones_with_their_other_entries_at_their_positions(): void
    {
        $this->given(['playlists' => [[
            'id' => 'friday',
            'name' => 'Friday 26.9.2025',
            'editable' => true,
            'items' => [
                ['track' => 'a'],
                ['other' => 'local_file', 'name' => 'Opening words', 'by' => 'Fixture DJ'],
                ['track' => 'b'],
                ['other' => 'episode', 'name' => 'Guided breath', 'by' => 'Moving stillness'],
                ['track' => 'a'],
                ['other' => 'unavailable'],
                ['track' => 'b'],
                ['other' => 'local_file', 'name' => 'Rain'],
            ],
        ]]]);
        $imported = self::imported();

        $state = new ExtraPlaylists()->addTo($imported, $this->directory);

        self::assertSame(['set', 'friday'], array_map(static fn (FakePlaylist $playlist): string => $playlist->id, $state->playlists));
        $friday = $state->playlist('friday');
        self::assertSame('Friday 26.9.2025', $friday->name);
        self::assertTrue($friday->editable);
        $items = [
            new FakeItem('a'),
            FakeItem::localFile('Opening words', 'Fixture DJ'),
            new FakeItem('b'),
            FakeItem::episode('Guided breath', 'Moving stillness'),
            new FakeItem('a'),
            FakeItem::unavailable(),
            new FakeItem('b'),
            FakeItem::localFile('Rain'),
        ];
        self::assertEquals($items, $friday->items);
        self::assertSame(FakePlaylist::snapshotOf($items), $friday->snapshot);
        self::assertSame($imported->tracks, $state->tracks);
        self::assertSame($imported->likedSongs, $state->likedSongs);
    }

    #[Test]
    public function a_read_only_playlist_stays_read_only(): void
    {
        $this->given(['playlists' => [['id' => 'theirs', 'name' => 'Theirs', 'editable' => false, 'items' => [['track' => 'a']]]]]);

        self::assertFalse(new ExtraPlaylists()->addTo(self::imported(), $this->directory)->playlist('theirs')->editable);
    }

    #[Test]
    public function a_track_the_import_does_not_have_is_refused(): void
    {
        $this->given(['playlists' => [['id' => 'friday', 'name' => 'Friday', 'editable' => true, 'items' => [['track' => 'zzz']]]]]);

        $this->expectExceptionMessage('extra-playlists.json: playlist "friday" holds the track "zzz", which the export does not have.');

        new ExtraPlaylists()->addTo(self::imported(), $this->directory);
    }

    #[Test]
    public function a_playlist_id_that_is_taken_is_refused(): void
    {
        $this->given(['playlists' => [['id' => 'set', 'name' => 'Set again', 'editable' => true, 'items' => []]]]);

        $this->expectExceptionMessage('extra-playlists.json: there is a playlist "set" already.');

        new ExtraPlaylists()->addTo(self::imported(), $this->directory);
    }

    #[Test]
    public function the_same_id_twice_in_the_file_is_refused(): void
    {
        $twice = ['id' => 'friday', 'name' => 'Friday', 'editable' => true, 'items' => []];
        $this->given(['playlists' => [$twice, $twice]]);

        $this->expectExceptionMessage('extra-playlists.json: there is a playlist "friday" already.');

        new ExtraPlaylists()->addTo(self::imported(), $this->directory);
    }

    #[Test]
    public function an_entry_of_another_kind_is_refused(): void
    {
        $this->given(['playlists' => [['id' => 'friday', 'name' => 'Friday', 'editable' => true, 'items' => [['other' => 'video', 'name' => 'Clip']]]]]);

        $this->expectExceptionMessage('extra-playlists.json: "video" is no kind of entry (local_file, episode, unavailable).');

        new ExtraPlaylists()->addTo(self::imported(), $this->directory);
    }

    #[Test]
    public function json_that_does_not_parse_is_refused(): void
    {
        file_put_contents($this->directory.'/extra-playlists.json', '{"playlists": [');

        $this->expectExceptionMessage('extra-playlists.json is no valid JSON: Syntax error');

        new ExtraPlaylists()->addTo(self::imported(), $this->directory);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function badShapes(): iterable
    {
        $friday = ['id' => 'friday', 'name' => 'Friday', 'editable' => true, 'items' => []];

        yield 'no object' => ['"playlists"', '"playlists" is missing'];
        yield 'no playlists' => [[], '"playlists" is missing'];
        yield 'playlists no list' => [['playlists' => ['a' => $friday]], '"playlists" is not a list'];
        yield 'id missing' => [['playlists' => [array_diff_key($friday, ['id' => 0])]], '"id" is missing'];
        yield 'name no string' => [['playlists' => [['name' => 7] + $friday]], '"name" is not a string'];
        yield 'editable no bool' => [['playlists' => [['editable' => 'yes'] + $friday]], '"editable" is not true or false'];
        yield 'items no list' => [['playlists' => [['items' => 'a'] + $friday]], '"items" is not a list'];
        yield 'item no object' => [['playlists' => [['items' => ['a']] + $friday]], 'playlist "friday" holds an entry that is no object'];
        yield 'track no string' => [['playlists' => [['items' => [['track' => 1]]] + $friday]], '"track" is not a string'];
        yield 'other no string' => [['playlists' => [['items' => [['other' => null]]] + $friday]], '"other" is not a string'];
        yield 'local file without name' => [['playlists' => [['items' => [['other' => 'local_file']]] + $friday]], '"name" is missing'];
        yield 'episode without name' => [['playlists' => [['items' => [['other' => 'episode']]] + $friday]], '"name" is missing'];
        yield 'by no string' => [['playlists' => [['items' => [['other' => 'episode', 'name' => 'E', 'by' => 3]]] + $friday]], '"by" is not a string'];
    }

    #[Test]
    #[DataProvider('badShapes')]
    public function a_file_of_another_shape_is_refused_by_the_field(mixed $data, string $problem): void
    {
        $this->given($data);

        $this->expectExceptionMessage('extra-playlists.json: '.$problem.'.');

        new ExtraPlaylists()->addTo(self::imported(), $this->directory);
    }

    private function given(mixed $data): void
    {
        file_put_contents($this->directory.'/extra-playlists.json', json_encode($data, \JSON_THROW_ON_ERROR));
    }

    private static function imported(): FakeSourceState
    {
        $items = [new FakeItem('a'), new FakeItem('b')];

        return new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, FakePlaylist::snapshotOf($items), $items)],
            [self::track('a'), self::track('b')],
            [new FakeItem('b', '2025-09-08T15:26:17+00:00')],
        );
    }

    private static function track(string $id): FakeTrack
    {
        return new FakeTrack($id, 'Track '.$id, ['Artist'], 200_000, null, null, '8A', 120.0);
    }
}
