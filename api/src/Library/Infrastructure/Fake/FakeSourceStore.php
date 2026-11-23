<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/** Where the fake source keeps its state: a JSON file in the app, memory in tests (architecture, decision 2). */
interface FakeSourceStore
{
    public function load(): FakeSourceState;

    public function save(FakeSourceState $state): void;
}
