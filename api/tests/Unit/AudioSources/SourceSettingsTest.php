<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources;

use App\AudioSources\LookupField;
use App\AudioSources\SourceSettings;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceSettingsTest extends TestCase
{
    /** @return iterable<string, array{LookupField, bool, bool, bool, bool}> field; takes: full, no ISRC, no artists, no title */
    public static function fields(): iterable
    {
        yield 'ISRC' => [LookupField::isrc(), true, false, true, true];
        yield 'artist and title' => [LookupField::artistAndTitle(), true, true, false, false];
        yield 'reference in the fake source' => [LookupField::referenceIn(Source::Fake), true, true, true, true];
        yield 'reference in Spotify' => [LookupField::referenceIn(Source::Spotify), false, false, false, false];
    }

    #[Test]
    #[DataProvider('fields')]
    public function a_recording_is_passed_when_it_has_what_the_source_needs(LookupField $field, bool $full, bool $noIsrc, bool $noArtists, bool $noTitle): void
    {
        $settings = new SourceSettings([$field], 1);

        self::assertSame($full, $settings->takes(self::recording('ISRC1', 'Copper', ['Ilse Dun'])));
        self::assertSame($noIsrc, $settings->takes(self::recording(null, 'Copper', ['Ilse Dun'])));
        self::assertSame($noArtists, $settings->takes(self::recording('ISRC1', 'Copper', [])));
        self::assertSame($noTitle, $settings->takes(self::recording('ISRC1', '', ['Ilse Dun'])));
    }

    #[Test]
    public function one_field_of_several_is_enough(): void
    {
        $settings = new SourceSettings([LookupField::isrc(), LookupField::artistAndTitle()], 1);

        self::assertTrue($settings->takes(self::recording(null, 'Copper', ['Ilse Dun'])));
        self::assertTrue($settings->takes(self::recording('ISRC1', 'Copper', [])));
        self::assertFalse($settings->takes(self::recording(null, 'Copper', [])));
    }

    #[Test]
    public function a_source_needs_a_field_and_takes_at_least_one_recording_per_batch(): void
    {
        self::assertSame(1, new SourceSettings([LookupField::isrc()], 1)->batchSize);
        foreach ([fn () => new SourceSettings([], 1), fn () => new SourceSettings([LookupField::isrc()], 0)] as $invalid) {
            try {
                $invalid();
                self::fail('refused');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @param list<string> $artists */
    private static function recording(?string $isrc, string $title, array $artists): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString('019ab0c0-3333-7000-8000-000000000001'), new TrackReference(Source::Fake, 'copper'), $isrc, $title, $artists, 200_000);
    }
}
