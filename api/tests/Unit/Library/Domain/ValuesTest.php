<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\Position;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValuesTest extends TestCase
{
    #[Test]
    public function a_track_reference_is_the_source_and_its_id(): void
    {
        $reference = new TrackReference(Source::Fake, 'KcoOA5EFSjtqYbKw7wKboX');

        self::assertSame(Source::Fake, $reference->source);
        self::assertSame('KcoOA5EFSjtqYbKw7wKboX', $reference->externalId);
        self::assertTrue($reference->equals(new TrackReference(Source::Fake, 'KcoOA5EFSjtqYbKw7wKboX')));
        self::assertFalse($reference->equals(new TrackReference(Source::Spotify, 'KcoOA5EFSjtqYbKw7wKboX')));
        self::assertFalse($reference->equals(new TrackReference(Source::Fake, 'other')));
    }

    #[Test]
    public function a_track_reference_needs_an_id(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A track reference needs the id the source uses.');

        new TrackReference(Source::Spotify, '');
    }

    #[Test]
    public function a_position_starts_at_zero(): void
    {
        self::assertSame(0, new Position(0)->value);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A position is 0 or more, got -1.');

        new Position(-1);
    }

    #[Test]
    public function a_recording_id_holds_a_uuid(): void
    {
        self::assertSame('019ab0c0-3333-7000-8000-000000000001', RecordingId::fromString('019ab0c0-3333-7000-8000-000000000001')->toString());
        self::assertSame('019ab0c0-3333-7000-8000-000000000001', (string) RecordingId::fromString('019ab0c0-3333-7000-8000-000000000001'));

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A recording id is a lowercase UUID, got "ZZFK2110005".');

        RecordingId::fromString('ZZFK2110005');
    }
}
