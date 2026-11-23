<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReferencesTest extends TestCase
{
    #[Test]
    public function a_playlist_reference_is_the_source_and_its_id(): void
    {
        $reference = new PlaylistReference(Source::Fake, 'flowing_2025');

        self::assertSame(Source::Fake, $reference->source);
        self::assertSame('flowing_2025', $reference->externalId);
    }

    #[Test]
    public function a_playlist_reference_needs_an_id(): void
    {
        $this->expectException(InvalidValue::class);

        new PlaylistReference(Source::Spotify, '');
    }

    #[Test]
    public function snapshots_are_equal_by_value(): void
    {
        self::assertTrue(new SnapshotId('a1')->equals(new SnapshotId('a1')));
        self::assertFalse(new SnapshotId('a1')->equals(new SnapshotId('a2')));
        self::assertSame('a1', new SnapshotId('a1')->value);
    }

    #[Test]
    public function a_snapshot_cannot_be_empty(): void
    {
        $this->expectException(InvalidValue::class);

        new SnapshotId('');
    }
}
