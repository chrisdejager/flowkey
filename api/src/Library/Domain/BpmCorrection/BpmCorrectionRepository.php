<?php

declare(strict_types=1);

namespace App\Library\Domain\BpmCorrection;

use App\Library\Domain\RecordingId;
use App\Library\Domain\UserId;

interface BpmCorrectionRepository
{
    public function find(UserId $user, RecordingId $recording): ?BpmCorrection;

    public function save(BpmCorrection $correction): void;

    public function remove(BpmCorrection $correction): void;
}
