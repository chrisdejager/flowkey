<?php

declare(strict_types=1);

namespace App\Library\Domain\AudioLookup;

interface AudioLookupRepository
{
    /**
     * The lookup, locked until the transaction it is read in ends (it must run in one), so a read that queues it and
     * a step that ends it never both act on what they saw before the other wrote.
     */
    public function get(): AudioLookup;

    public function save(AudioLookup $lookup): void;
}
