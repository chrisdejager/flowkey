<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\UserId;

interface LabelsQuery
{
    /** @return list<LabelView> her labels in the order she made them */
    public function forUser(UserId $user): array;
}
