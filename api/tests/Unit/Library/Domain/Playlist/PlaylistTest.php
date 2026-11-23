<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Playlist;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlaylistTest extends TestCase
{
    #[Test]
    public function from_source_holds_what_the_source_says(): void
    {
        $id = PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001');
        $user = UserId::fromString('019ab0c0-0000-7000-8000-000000000001');
        $reference = new PlaylistReference(Source::Fake, 'flowing_2025');

        $playlist = Playlist::fromSource($id, $user, $reference, 'Flowing 2025', new SnapshotId('s1'), true, false, 4);

        self::assertSame($id, $playlist->id());
        self::assertSame($user, $playlist->userId());
        self::assertSame($reference, $playlist->reference());
        self::assertSame('Flowing 2025', $playlist->name());
        self::assertSame('s1', $playlist->snapshot()->value);
        self::assertTrue($playlist->isEditable());
        self::assertFalse($playlist->itemsKnown());
        self::assertSame(4, $playlist->trackCount());
        self::assertSame(0, $playlist->version(), 'Doctrine sets the version on the first save');
    }

    #[Test]
    public function replaced_by_source_takes_over_everything_but_the_identity(): void
    {
        $playlist = self::playlist(trackCount: 4);

        $playlist->replacedBySource('Flowing 2025 (final)', new SnapshotId('s2'), false, true, 0);

        self::assertSame('Flowing 2025 (final)', $playlist->name());
        self::assertSame('s2', $playlist->snapshot()->value);
        self::assertFalse($playlist->isEditable());
        self::assertTrue($playlist->itemsKnown());
        self::assertSame(0, $playlist->trackCount());
        self::assertSame('flowing_2025', $playlist->reference()->externalId);
    }

    #[Test]
    public function a_track_count_cannot_be_negative(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A track count cannot be negative, got -1.');

        self::playlist(trackCount: -1);
    }

    #[Test]
    public function a_replacement_cannot_have_a_negative_track_count_and_changes_nothing(): void
    {
        $playlist = self::playlist(trackCount: 4);

        try {
            $playlist->replacedBySource('Other', new SnapshotId('s2'), false, true, -1);
            self::fail('A negative track count should be refused.');
        } catch (InvalidValue) {
        }

        self::assertSame('Flowing 2025', $playlist->name());
        self::assertSame(4, $playlist->trackCount());
    }

    private static function playlist(int $trackCount): Playlist
    {
        return Playlist::fromSource(
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'),
            UserId::fromString('019ab0c0-0000-7000-8000-000000000001'),
            new PlaylistReference(Source::Fake, 'flowing_2025'),
            'Flowing 2025',
            new SnapshotId('s1'),
            true,
            true,
            $trackCount,
        );
    }
}
