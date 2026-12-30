<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Fake;

use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\JsonFileFakeSourceStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The lock around a change of the fake source's file. Not a unit test: Infection reads files through its own stream
 * wrapper, which makes every flock a shared one, so under it "a second writer waits" fails for any mutant and counts
 * as a kill. The rest of the store is in tests/Unit/Library/Infrastructure/Fake/StoresTest.
 */
final class JsonFileStoreLockTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/fake-source-lock-'.bin2hex(random_bytes(4)).'.json';
        new JsonFileFakeSourceStore($this->path)->save(new FakeSourceState([]));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->path.'*') ?: []);
    }

    #[Test]
    public function a_second_writer_waits_until_the_change_is_done(): void
    {
        $lockedDuringTheChange = null;

        new JsonFileFakeSourceStore($this->path)->change(function (FakeSourceState $state) use (&$lockedDuringTheChange): FakeSourceState {
            $lockedDuringTheChange = !$this->lockable();

            return $state;
        });

        self::assertTrue($lockedDuringTheChange, 'a second writer waits');
        self::assertTrue($this->lockable(), 'the lock is released afterwards');
    }

    #[Test]
    public function a_failed_change_releases_the_lock(): void
    {
        try {
            new JsonFileFakeSourceStore($this->path)->change(static fn (): FakeSourceState => throw new \RuntimeException('refused'));
            self::fail('no exception');
        } catch (\RuntimeException $e) {
            self::assertSame('refused', $e->getMessage());
        }

        self::assertTrue($this->lockable());
    }

    /** Whether another open file could take the lock now (flock locks belong to the open file, also within one process). */
    private function lockable(): bool
    {
        $handle = fopen($this->path.'.lock', 'c');
        self::assertNotFalse($handle);
        try {
            return flock($handle, \LOCK_EX | \LOCK_NB);
        } finally {
            fclose($handle);
        }
    }
}
