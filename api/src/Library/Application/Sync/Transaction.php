<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

/**
 * One all-or-nothing unit of the sync (DbalTransaction): what is written inside the closure is committed together, or
 * not at all. The sync commits once per playlist instead of once per write, and a run that stops halfway leaves whole
 * playlists behind, never half of one. Nested use joins the outer transaction.
 */
interface Transaction
{
    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function run(\Closure $work): mixed;
}
