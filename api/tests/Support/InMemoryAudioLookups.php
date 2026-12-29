<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\AudioLookupRepository;

/** The lookup's one row, in memory, for unit tests. */
final class InMemoryAudioLookups implements AudioLookupRepository
{
    public int $saves = 0;

    public function __construct(public AudioLookup $lookup)
    {
    }

    public function get(): AudioLookup
    {
        return $this->lookup;
    }

    public function save(AudioLookup $lookup): void
    {
        $this->lookup = $lookup;
        ++$this->saves;
    }
}
