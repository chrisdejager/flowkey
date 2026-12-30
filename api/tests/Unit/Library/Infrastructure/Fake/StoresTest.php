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
    public function the_json_file_store_sees_what_another_process_wrote(): void
    {
        $path = $this->directory.'/var/state.json';
        $store = new JsonFileFakeSourceStore($path);
        $store->save(self::state());
        $written = (string) file_get_contents($path);
        file_put_contents($path.'.later', str_replace('Flowing 2025', 'Flowing 2025 and later', $written));
        $store->load();
        $store->load(); // from memory: PHP itself now remembers the file's size too

        // Really another process: a read or write of PHP's own would make it forget the size.
        $process = proc_open(['cp', $path.'.later', $path], [], $pipes);
        self::assertIsResource($process);
        self::assertSame(0, proc_close($process));
        self::assertSame('Flowing 2025 and later', $store->load()->playlists[0]->name, 'another size');

        file_put_contents($path, str_replace('Flowing 2025', 'Flowing 2026 and later', $written));
        touch($path, time() + 10);
        self::assertSame('Flowing 2026 and later', $store->load()->playlists[0]->name, 'as long, but later');
    }

    #[Test]
    public function a_change_before_there_is_a_state_says_how_to_make_one(): void
    {
        $this->expectExceptionMessage('The fake source has no state at '.$this->directory.'/var/state.json yet: run make fixtures.');

        new JsonFileFakeSourceStore($this->directory.'/var/state.json')->change(static fn (FakeSourceState $state): FakeSourceState => $state);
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
    public function the_json_file_store_changes_the_state_on_disk(): void
    {
        $path = $this->directory.'/var/state.json';
        new JsonFileFakeSourceStore($path)->save(new FakeSourceState([]));
        $store = new JsonFileFakeSourceStore($path);
        new JsonFileFakeSourceStore($path)->save(self::state()); // another process wrote after this store was made

        $changed = $store->change(static fn (FakeSourceState $state): FakeSourceState => new FakeSourceState([], likedSongs: [new FakeItem(\count($state->playlists).' playlist')]));

        self::assertEquals(new FakeSourceState([], likedSongs: [new FakeItem('1 playlist')]), $changed, 'the change saw the state on disk');
        self::assertEquals($changed, new JsonFileFakeSourceStore($path)->load());
    }

    #[Test]
    public function a_failed_change_writes_nothing(): void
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

    private static function state(): FakeSourceState
    {
        return new FakeSourceState([new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', [new FakeItem('t1'), new FakeItem('t2', '2026-01-01T00:00:00+00:00')])]);
    }
}
