<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * One all-or-nothing unit (DbalTransaction): what is written inside the closure is committed together, or not at all,
 * and a row lock taken inside holds until it ends. The sync commits once per playlist, so a run that stops halfway
 * leaves whole playlists behind; AccessTokens refreshes a token under the account's row lock. Nested use joins the
 * outer transaction.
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

    /** Whether work runs inside a transaction now: then nothing written commits before that transaction does. */
    public function isOpen(): bool;
}
