<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\BpmCorrection;

use App\Library\Domain\BpmCorrection\BpmCorrection;
use App\Library\Domain\BpmFactor;
use App\Library\Domain\RecordingId;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BpmCorrectionTest extends TestCase
{
    private const string USER = '019ab0c0-0000-7000-8000-000000000001';
    private const string RECORDING = '019ab0c0-3333-7000-8000-000000000001';

    #[Test]
    public function a_new_correction_holds_the_djs_its_recording_and_its_factor(): void
    {
        $correction = BpmCorrection::of(UserId::fromString(self::USER), RecordingId::fromString(self::RECORDING), BpmFactor::Double);

        self::assertSame(self::USER, $correction->userId()->toString());
        self::assertSame(self::RECORDING, $correction->recordingId()->toString());
        self::assertSame(BpmFactor::Double, $correction->factor());
        self::assertSame(0, $correction->version());
    }

    #[Test]
    public function the_dj_can_change_it_to_the_other_factor_and_back(): void
    {
        $correction = BpmCorrection::of(UserId::fromString(self::USER), RecordingId::fromString(self::RECORDING), BpmFactor::Double);

        $correction->changeTo(BpmFactor::Half);
        self::assertSame(BpmFactor::Half, $correction->factor());

        $correction->changeTo(BpmFactor::Double);
        $correction->changeTo(BpmFactor::Double);
        self::assertSame(BpmFactor::Double, $correction->factor());
    }
}
