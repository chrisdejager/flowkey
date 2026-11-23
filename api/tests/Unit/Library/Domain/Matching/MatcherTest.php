<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Matching;

use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Matching\Candidate;
use App\Library\Domain\Matching\Matcher;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MatcherTest extends TestCase
{
    #[Test]
    public function newest_found_first_by_default(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Track L', foundOn: '2026-03-03'),
            self::candidate('Track M', foundOn: '2026-10-12'),
            self::candidate('Track K', foundOn: '2026-03-02'),
        ]);

        self::assertSame(['Track M', 'Track L', 'Track K'], self::titles($ranked));
    }

    #[Test]
    public function unknown_found_on_goes_last(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Moss & Ember', foundOn: null, bpm: 110.0),
            self::candidate('Old', foundOn: '2013-01-01'),
            self::candidate('Unknown too', foundOn: null, bpm: 111.0),
            self::candidate('New', foundOn: '2026-01-01'),
        ]);

        self::assertSame(['New', 'Old', 'Moss & Ember', 'Unknown too'], self::titles($ranked));
    }

    #[Test]
    public function ties_break_on_bpm_distance_then_artist_then_title(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Far', bpm: 117.0),
            self::candidate('Below', bpm: 107.0, artist: 'Zed'),
            self::candidate('b title', bpm: 113.0, artist: 'ayla'),
            self::candidate('A title', bpm: 113.0, artist: 'Ayla'),
            self::candidate('Mira', bpm: 107.0, artist: 'mira'),
            self::candidate('Close', bpm: 110.5),
        ]);

        self::assertSame(['Close', 'A title', 'b title', 'Mira', 'Below', 'Far'], self::titles($ranked));
    }

    #[Test]
    public function all_artists_count_for_the_tie_break(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            new Candidate(self::id(1), new TrackReference(Source::Fake, 'b'), 'Second', ['Lune', 'Ola Brisk'], CamelotKey::fromString('8A'), new Bpm(110.0), null, null),
            new Candidate(self::id(2), new TrackReference(Source::Fake, 'a'), 'First', ['Lune', 'Al'], CamelotKey::fromString('8A'), new Bpm(110.0), null, null),
        ]);

        self::assertSame(['First', 'Second'], self::titles($ranked));
    }

    private static function candidate(string $title, ?string $foundOn = '2026-01-01', float $bpm = 112.0, string $artist = 'Ilse Dun'): Candidate
    {
        return new Candidate(self::id(crc32($title)), new TrackReference(Source::Fake, $title), $title, [$artist], CamelotKey::fromString('8A'), new Bpm($bpm),
            null === $foundOn ? null : new \DateTimeImmutable($foundOn), null);
    }

    private static function id(int $n): RecordingId
    {
        return RecordingId::fromString(\sprintf('019ab0c0-3333-7000-8000-%012d', $n));
    }

    /**
     * @param list<Candidate> $candidates
     *
     * @return list<string>
     */
    private static function titles(array $candidates): array
    {
        return array_map(static fn (Candidate $candidate): string => $candidate->title, $candidates);
    }
}
