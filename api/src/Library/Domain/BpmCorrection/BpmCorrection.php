<?php

declare(strict_types=1);

namespace App\Library\Domain\BpmCorrection;

use App\Library\Domain\BpmFactor;
use App\Library\Domain\RecordingId;
use App\Shared\Domain\UserId;

/**
 * The DJ's correction of one recording's BPM (spec, US10): half or double what the provider says, per user. No
 * correction is no aggregate: taking it away removes it (CorrectBpmHandler).
 */
final class BpmCorrection
{
    /** Doctrine's optimistic lock (Mapping/BpmCorrection.BpmCorrection.orm.xml); no domain method touches it. */
    private int $version = 0;

    /** The factor as the column holds it (0.5 or 2), so SQL can multiply by it; the domain hands out BpmFactor. */
    private float $factor;

    private function __construct(
        private readonly UserId $userId,
        private readonly RecordingId $recordingId,
        BpmFactor $factor,
    ) {
        $this->factor = $factor->number();
    }

    public static function of(UserId $user, RecordingId $recording, BpmFactor $factor): self
    {
        return new self($user, $recording, $factor);
    }

    /** Idempotent: the same factor again changes nothing, so Doctrine writes nothing. */
    public function changeTo(BpmFactor $factor): void
    {
        $this->factor = $factor->number();
    }

    public function factor(): BpmFactor
    {
        return BpmFactor::fromNumber($this->factor);
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function recordingId(): RecordingId
    {
        return $this->recordingId;
    }

    /** 0 until the first save; every save that changes the factor increments it. */
    public function version(): int
    {
        return $this->version;
    }
}
