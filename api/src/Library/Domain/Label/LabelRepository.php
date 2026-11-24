<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

use App\Library\Domain\LabelId;
use App\Library\Domain\UserId;

interface LabelRepository
{
    public function find(UserId $user, LabelId $id): ?Label;

    /** Whether another label of hers than $except has this name (regardless of case). */
    public function nameTaken(UserId $user, LabelName $name, LabelId $except): bool;

    /** The place after her last label: new labels go to the end. */
    public function nextSortOrder(UserId $user): int;

    public function save(Label $label): void;
}
