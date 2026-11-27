<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Matching;

use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\LabelId;
use App\Library\Domain\Matching\Candidate;
use App\Library\Domain\Matching\LabelFilter;
use App\Library\Domain\Matching\Matcher;
use App\Library\Domain\Matching\SuggestionSort;
use App\Library\Domain\RecordingId;
use App\Library\Domain\ReleaseDate;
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
        ], LabelFilter::none(), SuggestionSort::NewestFound);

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
        ], LabelFilter::none(), SuggestionSort::NewestFound);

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
        ], LabelFilter::none(), SuggestionSort::NewestFound);

        self::assertSame(['Close', 'A title', 'b title', 'Mira', 'Below', 'Far'], self::titles($ranked));
    }

    #[Test]
    public function all_artists_count_for_the_tie_break(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            new Candidate(self::id(1), new TrackReference(Source::Fake, 'b'), 'Second', ['Lune', 'Ola Brisk'], CamelotKey::fromString('8A'), new Bpm(110.0), null, null, 0),
            new Candidate(self::id(2), new TrackReference(Source::Fake, 'a'), 'First', ['Lune', 'Al'], CamelotKey::fromString('8A'), new Bpm(110.0), null, null, 0),
        ], LabelFilter::none(), SuggestionSort::NewestFound);

        self::assertSame(['First', 'Second'], self::titles($ranked));
    }

    #[Test]
    public function newest_release_compares_by_precision(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Year 2019', released: '2019'),
            self::candidate('March 2019', released: '2019-03'),
            self::candidate('Day 2019-03-15', released: '2019-03-15'),
            self::candidate('Year 2020', released: '2020'),
            self::candidate('Unknown', released: null),
            self::candidate('Year 2018', released: '2018'),
        ], LabelFilter::none(), SuggestionSort::NewestRelease);

        self::assertSame(['Year 2020', 'Day 2019-03-15', 'March 2019', 'Year 2019', 'Year 2018', 'Unknown'], self::titles($ranked));
    }

    #[Test]
    public function newest_release_breaks_ties_on_bpm_distance_then_artist_then_title(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Far', released: '2020', bpm: 118.0),
            self::candidate('B', released: '2020', bpm: 111.0),
            self::candidate('A', released: '2020', bpm: 111.0),
            self::candidate('Z', released: '2020', bpm: 109.0, artist: 'Zed'),
            self::candidate('Unknown near', released: null, bpm: 110.0),
            self::candidate('Unknown far', released: null, bpm: 115.0),
        ], LabelFilter::none(), SuggestionSort::NewestRelease);

        self::assertSame(['A', 'B', 'Z', 'Far', 'Unknown near', 'Unknown far'], self::titles($ranked));
    }

    #[Test]
    public function closest_bpm_then_newest_found(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Far', bpm: 119.0, foundOn: '2026-12-01'),
            self::candidate('Below old', bpm: 108.0, foundOn: '2020-01-01'),
            self::candidate('Above new', bpm: 112.0, foundOn: '2026-01-01'),
            self::candidate('Below unknown', bpm: 108.0, foundOn: null),
            self::candidate('Exact', bpm: 110.0, foundOn: '2001-01-01'),
        ], LabelFilter::none(), SuggestionSort::ClosestBpm);

        self::assertSame(['Exact', 'Above new', 'Below old', 'Below unknown', 'Far'], self::titles($ranked));
    }

    #[Test]
    public function closest_bpm_ties_on_found_break_on_artist_then_title(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('b', artist: 'Ayla'),
            self::candidate('z', artist: 'Ayla'),
            self::candidate('a', artist: 'Zed'),
            self::candidate('c', artist: 'ayla'),
        ], LabelFilter::none(), SuggestionSort::ClosestBpm);

        self::assertSame(['b', 'c', 'z', 'a'], self::titles($ranked));
    }

    #[Test]
    public function label_filter_keeps_tracks_with_any_chosen_label_and_drops_unlabelled(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Flowing only', labels: [self::label(1, 'Flowing')]),
            self::candidate('Unlabelled'),
            self::candidate('Lyrisch only', labels: [self::label(2, 'Lyrisch')]),
            self::candidate('Staccato only', labels: [self::label(3, 'Staccato')]),
            self::candidate('Staccato and Lyrisch', labels: [self::label(3, 'Staccato'), self::label(2, 'Lyrisch')]),
        ], LabelFilter::of(self::label(1, 'Flowing')->id, self::label(2, 'Lyrisch')->id), SuggestionSort::NewestFound);

        self::assertSame(['Flowing only', 'Lyrisch only', 'Staccato and Lyrisch'], self::titles($ranked));
    }

    #[Test]
    public function no_label_chosen_keeps_everything(): void
    {
        $ranked = new Matcher()->rank(new Bpm(110.0), [
            self::candidate('Unlabelled'),
            self::candidate('Labelled', labels: [self::label(1, 'Flowing')]),
        ], LabelFilter::none(), SuggestionSort::NewestFound);

        self::assertCount(2, $ranked);
    }

    /** @param list<LabelTag> $labels */
    private static function candidate(string $title, ?string $foundOn = '2026-01-01', float $bpm = 112.0, string $artist = 'Ilse Dun', ?string $released = null, array $labels = []): Candidate
    {
        return new Candidate(self::id(crc32($title)), new TrackReference(Source::Fake, $title), $title, [$artist], CamelotKey::fromString('8A'), new Bpm($bpm),
            null === $foundOn ? null : new \DateTimeImmutable($foundOn), null === $released ? null : ReleaseDate::fromSourceString($released), 180000, $labels);
    }

    private static function label(int $n, string $name): LabelTag
    {
        return new LabelTag(LabelId::fromString(\sprintf('019ab0c0-2222-7000-8000-%012d', $n)), $name);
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
