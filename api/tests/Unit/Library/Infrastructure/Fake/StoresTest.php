<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Library\Infrastructure\Fake\JsonFileFakeSourceStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StoresTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/fake-source-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory.'/var')) {
            chmod($this->directory.'/var', 0o775);
            array_map(unlink(...), glob($this->directory.'/var/*') ?: []);
            rmdir($this->directory.'/var');
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    #[Test]
    public function the_in_memory_store_starts_empty_and_keeps_the_last_state(): void
    {
        $store = new InMemoryFakeSourceStore();
        self::assertEquals(new FakeSourceState([]), $store->load());

        $store->save(self::state());

        self::assertEquals(self::state(), $store->load());
    }

    #[Test]
    public function the_json_file_store_creates_its_directory_and_reads_back_what_it_wrote(): void
    {
        $path = $this->directory.'/var/state.json';
        $store = new JsonFileFakeSourceStore($path);

        $store->save(self::state());

        self::assertEquals(self::state(), new JsonFileFakeSourceStore($path)->load());
        self::assertSame([$path], glob($this->directory.'/var/*'), 'no temporary file is left behind');
        self::assertSame(0o775 & ~umask(), fileperms($this->directory.'/var') & 0o777, 'group-writable, like var/');
    }

    #[Test]
    public function the_json_file_store_reads_the_file_once_until_it_changes(): void
    {
        $path = $this->directory.'/var/state.json';
        $store = new JsonFileFakeSourceStore($path);
        $store->save(self::state());

        self::assertSame($store->load(), $store->load(), 'the same state, not read again');

        $other = new FakeSourceState([new FakePlaylist('other-playlist-with-a-longer-id', 'Other', true, 's', [])]);
        new JsonFileFakeSourceStore($path)->save($other); // another process writes the file
        self::assertEquals($other, $store->load());
        $store->save(self::state());
        self::assertEquals(self::state(), $store->load());
    }

    #[Test]
    public function the_json_file_is_readable_for_debugging(): void
    {
        $path = $this->directory.'/var/state.json';

        new JsonFileFakeSourceStore($path)->save(new FakeSourceState([new FakePlaylist('p', 'Perjantaitanssit 6.3.2026 / ä', true, 's', [])]));

        self::assertSame(<<<'JSON'
            {
                "playlists": [
                    {
                        "id": "p",
                        "name": "Perjantaitanssit 6.3.2026 / ä",
                        "editable": true,
                        "snapshot": "s",
                        "items": []
                    }
                ],
                "tracks": [],
                "likedSongs": [],
                "busyUntil": null
            }

            JSON, file_get_contents($path));
    }

    #[Test]
    public function saving_again_replaces_the_state(): void
    {
        $path = $this->directory.'/var/state.json';
        $store = new JsonFileFakeSourceStore($path);
        $store->save(self::state());

        $store->save(new FakeSourceState([]));

        self::assertEquals(new FakeSourceState([]), $store->load());
    }

    #[Test]
    public function the_in_memory_store_changes_its_state(): void
    {
        $store = new InMemoryFakeSourceStore();
        $store->save(self::state());

        $changed = $store->change(static fn (FakeSourceState $state): FakeSourceState => new FakeSourceState([], likedSongs: [new FakeItem(\count($state->playlists).' playlist')]));

        self::assertEquals(new FakeSourceState([], likedSongs: [new FakeItem('1 playlist')]), $changed);
        self::assertSame($changed, $store->load());
    }

    #[Test]
    public function the_json_file_store_changes_the_state_on_disk_under_a_lock(): void
    {
        $path = $this->directory.'/var/state.json';
        new JsonFileFakeSourceStore($path)->save(new FakeSourceState([]));
        $store = new JsonFileFakeSourceStore($path);
        new JsonFileFakeSourceStore($path)->save(self::state()); // another process wrote after this store was made
        $lockedDuringTheChange = null;

        $changed = $store->change(function (FakeSourceState $state) use ($path, &$lockedDuringTheChange): FakeSourceState {
            $lockedDuringTheChange = !self::lockable($path.'.lock');

            return new FakeSourceState([], likedSongs: [new FakeItem(\count($state->playlists).' playlist')]);
        });

        self::assertTrue($lockedDuringTheChange, 'a second writer waits');
        self::assertTrue(self::lockable($path.'.lock'), 'the lock is released afterwards');
        self::assertEquals(new FakeSourceState([], likedSongs: [new FakeItem('1 playlist')]), $changed, 'the change saw the state on disk');
        self::assertEquals($changed, new JsonFileFakeSourceStore($path)->load());
    }

    #[Test]
    public function a_failed_change_writes_nothing_and_releases_the_lock(): void
    {
        $path = $this->directory.'/var/state.json';
        $store = new JsonFileFakeSourceStore($path);
        $store->save(self::state());

        try {
            $store->change(static fn (): FakeSourceState => throw new \RuntimeException('refused'));
            self::fail('no exception');
        } catch (\RuntimeException $e) {
            self::assertSame('refused', $e->getMessage());
        }

        self::assertEquals(self::state(), $store->load());
        self::assertTrue(self::lockable($path.'.lock'));
    }

    #[Test]
    public function a_change_that_cannot_lock_says_where(): void
    {
        mkdir($this->directory.'/var', 0o775, true);
        chmod($this->directory.'/var', 0o555);

        $this->expectExceptionMessage('Cannot lock '.$this->directory.'/var/state.json.lock.');

        new JsonFileFakeSourceStore($this->directory.'/var/state.json')->change(static fn (FakeSourceState $state): FakeSourceState => $state);
    }

    #[Test]
    public function a_store_without_a_file_says_to_seed_it(): void
    {
        $this->expectExceptionMessage('The fake source has no state at /nonexistent/state.json yet: run make fixtures.');

        new JsonFileFakeSourceStore('/nonexistent/state.json')->load();
    }

    #[Test]
    public function a_directory_is_not_a_state_file(): void
    {
        $this->expectExceptionMessage('The fake source has no state at '.sys_get_temp_dir().' yet: run make fixtures.');

        new JsonFileFakeSourceStore(sys_get_temp_dir())->load();
    }

    #[Test]
    public function a_write_that_fails_says_where(): void
    {
        mkdir($this->directory.'/var', 0o775, true);
        chmod($this->directory.'/var', 0o555);

        $this->expectExceptionMessage('Cannot write the fake source state to '.$this->directory.'/var/state.json.tmp.');

        new JsonFileFakeSourceStore($this->directory.'/var/state.json')->save(self::state());
    }

    /** Whether another open file could take the lock now (flock locks belong to the open file, also within one process). */
    private static function lockable(string $path): bool
    {
        $handle = fopen($path, 'c');
        self::assertNotFalse($handle);
        try {
            return flock($handle, \LOCK_EX | \LOCK_NB);
        } finally {
            fclose($handle);
        }
    }

    private static function state(): FakeSourceState
    {
        return new FakeSourceState([new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', [new FakeItem('t1'), new FakeItem('t2', '2026-01-01T00:00:00+00:00')])]);
    }
}
