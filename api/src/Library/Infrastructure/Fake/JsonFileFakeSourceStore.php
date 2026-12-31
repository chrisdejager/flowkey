<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/**
 * The fake source's state in one JSON file (var/fake-source/state.json), so the app the DJ tries survives restarts and
 * its changes persist. Written whole to a temporary file and renamed into place, so a reader never sees half a file.
 * A change (load, change, save) holds an exclusive flock on a lock file next to it, so two changes never overwrite
 * each other. Fine for one DJ; wrong for anything concurrent (program design, least confident decision 5).
 */
final class JsonFileFakeSourceStore implements FakeSourceStore
{
    /** The state read last, with the file's modification time and size at that moment: a sync reads it thousands of times. */
    private ?FakeSourceState $cached = null;
    /** @var array{int|false, int|false}|null */
    private ?array $cachedStamp = null;

    public function __construct(private readonly string $path)
    {
    }

    public function load(): FakeSourceState
    {
        clearstatcache(true, $this->path);
        $stamp = is_file($this->path) ? [filemtime($this->path), filesize($this->path)] : null;
        if (null !== $this->cached && $stamp === $this->cachedStamp) {
            return $this->cached;
        }

        $json = is_file($this->path) ? file_get_contents($this->path) : false;
        if (false === $json) {
            throw new \RuntimeException(\sprintf('The fake source has no state at %s yet: run make fixtures.', $this->path));
        }

        $this->cachedStamp = $stamp;

        return $this->cached = FakeSourceState::fromArray(json_decode($json, true, flags: \JSON_THROW_ON_ERROR));
    }

    public function change(\Closure $change): FakeSourceState
    {
        $this->ensureDirectory();
        $lock = @fopen($this->path.'.lock', 'c'); // @: reported by the exception below, with the path
        if (false === $lock || !flock($lock, \LOCK_EX)) {
            throw new \RuntimeException(\sprintf('Cannot lock %s.lock.', $this->path));
        }
        try {
            $changed = $change($this->load());
            $this->save($changed);

            return $changed;
        } finally {
            fclose($lock); // releases the lock
        }
    }

    public function save(FakeSourceState $state): void
    {
        $this->ensureDirectory();
        $temporary = $this->path.'.tmp';
        $json = json_encode($state->toArray(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        // @: the failure is reported by the exception below, with the path, instead of a PHP warning.
        if (false === @file_put_contents($temporary, $json."\n")) {
            throw new \RuntimeException(\sprintf('Cannot write the fake source state to %s.', $temporary));
        }
        rename($temporary, $this->path);
    }

    private function ensureDirectory(): void
    {
        $directory = \dirname($this->path);
        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }
    }
}
