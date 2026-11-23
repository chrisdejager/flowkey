<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/** Where the fake source keeps its state: a JSON file in the app, memory in tests (architecture, decision 2). */
interface FakeSourceStore
{
    public function load(): FakeSourceState;

    public function save(FakeSourceState $state): void;

    /**
     * Load, change, save as one step: no other change gets in between (the JSON file holds a lock meanwhile). When
     * $change throws, nothing is saved.
     *
     * @param \Closure(FakeSourceState): FakeSourceState $change
     *
     * @return FakeSourceState the saved state
     */
    public function change(\Closure $change): FakeSourceState;
}
