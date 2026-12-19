<?php

declare(strict_types=1);

namespace App\Tests\Unit\Playback\Domain;

use App\Playback\Domain\InvalidValue;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PositionMsTest extends TestCase
{
    #[Test]
    public function a_position_is_zero_or_more(): void
    {
        self::assertSame(0, new PositionMs(0)->value);
        self::assertSame(90000, new PositionMs(90000)->value);

        $this->expectException(InvalidValue::class);
        new PositionMs(-1);
    }

    #[Test]
    public function a_track_reference_needs_a_source_and_an_id(): void
    {
        self::assertSame('abc', new TrackReference('fake', 'abc')->externalId);

        $this->expectException(InvalidValue::class);
        new TrackReference('fake', '');
    }

    #[Test]
    public function a_track_reference_needs_a_source(): void
    {
        $this->expectException(InvalidValue::class);
        new TrackReference('', 'abc');
    }

    #[Test]
    public function a_playlist_context_needs_a_source_and_an_id(): void
    {
        self::assertSame('spotify', new PlaylistContext('spotify', 'p1')->source);
        self::assertSame('p1', new PlaylistContext('spotify', 'p1')->externalId);

        $this->expectException(InvalidValue::class);
        new PlaylistContext('spotify', '');
    }

    #[Test]
    public function a_playlist_context_needs_a_source(): void
    {
        $this->expectException(InvalidValue::class);
        new PlaylistContext('', 'p1');
    }
}
