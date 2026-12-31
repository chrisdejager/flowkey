<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Shared\Domain\UserId;

interface LabelsQuery
{
    /** @return list<LabelView> the DJ's labels in the order the DJ made them */
    public function forUser(UserId $user): array;
}
