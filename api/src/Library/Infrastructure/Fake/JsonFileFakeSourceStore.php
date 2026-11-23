<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/**
 * The fake source's state in one JSON file (var/fake-source/state.json), so the app she tries survives restarts and
 * its changes persist. Written whole to a temporary file and renamed into place, so a reader never sees half a file.
 * Fine for one DJ; wrong for anything concurrent (program design, least confident decision 5). The lock around a
 * read-modify-write comes with the first change that needs one (insert, slice 3).
 */
final readonly class JsonFileFakeSourceStore implements FakeSourceStore
{
    public function __construct(private string $path)
    {
    }

    public function load(): FakeSourceState
    {
        $json = is_file($this->path) ? file_get_contents($this->path) : false;
        if (false === $json) {
            throw new \RuntimeException(\sprintf('The fake source has no state at %s yet: run make fixtures.', $this->path));
        }

        return FakeSourceState::fromArray(json_decode($json, true, flags: \JSON_THROW_ON_ERROR));
    }

    public function save(FakeSourceState $state): void
    {
        $directory = \dirname($this->path);
        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        $temporary = $this->path.'.tmp';
        $json = json_encode($state->toArray(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        // @: the failure is reported by the exception below, with the path, instead of a PHP warning.
        if (false === @file_put_contents($temporary, $json."\n")) {
            throw new \RuntimeException(\sprintf('Cannot write the fake source state to %s.', $temporary));
        }
        rename($temporary, $this->path);
    }
}
