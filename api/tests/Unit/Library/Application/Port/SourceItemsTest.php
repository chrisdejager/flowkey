<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Port;

use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\InvalidValue;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceItemsTest extends TestCase
{
    #[Test]
    public function every_entry_counts_tracks_and_other_entries(): void
    {
        $track = new SourceTrack(new TrackReference(Source::Fake, 't1'), 'T', ['A'], 1000, null, null, null);

        self::assertSame(3, new SourceItems([$track, $track], 1)->entryCount());
        self::assertSame(0, new SourceItems([])->entryCount());
    }

    #[Test]
    public function a_negative_number_of_other_entries_is_refused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A playlist cannot hold -1 other entries.');

        new SourceItems([], -1);
    }
}
