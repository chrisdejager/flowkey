<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Domain\BpmCorrection\BpmCorrection;
use App\Library\Domain\BpmCorrection\BpmCorrectionRepository;
use App\Library\Domain\BpmFactor;
use App\Library\Domain\RecordingId;

final readonly class CorrectBpmHandler
{
    public function __construct(private CurrentUser $user, private BpmCorrectionRepository $corrections)
    {
    }

    public function __invoke(CorrectBpm $command): void
    {
        $user = $this->user->id();
        $recording = RecordingId::fromString($command->recordingId);
        $correction = $this->corrections->find($user, $recording);
        if (BpmFactor::NONE === $command->factor) {
            if (null !== $correction) {
                $this->corrections->remove($correction);
            }

            return;
        }
        $factor = BpmFactor::fromNumber($command->factor);
        if (null === $correction) {
            $this->corrections->save(BpmCorrection::of($user, $recording, $factor));

            return;
        }
        $correction->changeTo($factor);
        $this->corrections->save($correction);
    }
}
