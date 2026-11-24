<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/** The fake source's state for tests: starts empty, lives as long as the container. */
final class InMemoryFakeSourceStore implements FakeSourceStore
{
    private FakeSourceState $state;

    public function __construct()
    {
        $this->state = new FakeSourceState([]);
    }

    public function load(): FakeSourceState
    {
        return $this->state;
    }

    public function save(FakeSourceState $state): void
    {
        $this->state = $state;
    }

    public function change(\Closure $change): FakeSourceState
    {
        return $this->state = $change($this->state);
    }
}
