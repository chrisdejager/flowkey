<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

/**
 * The made-up music: artists and tracks, each built from the word lists and the dice. A handful of artists dominate a
 * DJ's library (the first ones are picked far more often), and each has a home rhythm most of its music is of.
 */
final class Catalogue
{
    private const int ARTISTS = 240;
    private const int DAY = 86_400;
    private const int YEAR = 365 * self::DAY;
    private const float WITHOUT_FEATURES = 0.03;
    private const string ISRC_REGISTRANT = 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789';

    /** @var list<SampleArtist> */
    private array $artists = [];

    /** @var array<string, list<SampleArtist>> by home rhythm */
    private array $byHome = [];

    /** @var array<string, true> the ISRCs given out, so no two recordings share one by chance */
    private array $isrcs = [];

    public function __construct(private readonly Dice $dice)
    {
        $taken = [];
        while (\count($this->artists) < self::ARTISTS) {
            $name = $this->artistName();
            if (isset($taken[strtolower($name)])) {
                continue;
            }
            $taken[strtolower($name)] = true;
            $artist = new SampleArtist($name, $this->rhythm(), 1 / (\count($this->artists) + 3));
            $this->artists[] = $artist;
            $this->byHome[$artist->home->value][] = $artist;
        }
    }

    public function rhythm(): Rhythm
    {
        return $this->dice->pick(Rhythm::cases());
    }

    /** An artist, more likely one of the first; with a rhythm most likely one whose music is mostly of it. */
    public function artist(?Rhythm $rhythm = null): SampleArtist
    {
        $home = null === $rhythm ? [] : ($this->byHome[$rhythm->value] ?? []);
        $pool = [] !== $home && $this->dice->chance(0.6) ? $home : $this->artists;

        return $this->dice->weighted($pool, array_map(static fn (SampleArtist $artist): float => $artist->weight, $pool));
    }

    /**
     * A new track of the rhythm, first added to the DJ's library at $latest (seconds), so released before that. A case
     * the previews show passes its title or artists, and $withFeatures when it must have a key.
     *
     * @param non-empty-list<SampleArtist>|null $artists
     */
    public function track(Rhythm $rhythm, int $latest, ?string $title = null, ?array $artists = null, bool $withFeatures = false): SampleTrack
    {
        $title ??= $this->title();
        $credited = $artists ?? $this->credits($rhythm);
        [$name, $credited] = null === $artists ? $this->remixed($title, $credited) : [$title, $credited];
        [$released, $releasedText] = $this->releaseBefore($latest);
        $long = Rhythm::Stillness === $rhythm ? 60_000 : 0;
        [$key, $bpm, $energy] = $this->features($rhythm, $withFeatures);

        return new SampleTrack(
            $this->dice->id(),
            $name,
            array_map(static fn (SampleArtist $artist): string => $artist->name, $credited),
            $this->dice->int(200_000 + $long, 480_000 + $long),
            $this->isrc((int) substr($releasedText, 0, 4)),
            $released,
            $releasedText,
            $key,
            $bpm,
            $energy,
            $rhythm,
            $this->dice->chance(0.25),
        );
    }

    /** The same recording under a second Spotify id: another release of it (an album after the single), same ISRC. */
    public function twin(SampleTrack $original): SampleTrack
    {
        [$released, $releasedText] = $this->releaseBefore($original->released + self::DAY);

        return $original->twin($this->dice->id(), $released, $releasedText);
    }

    /** A title with a comma in it. */
    public function commaTitle(): string
    {
        return Words::titleCase($this->noun()).', '.Words::titleCase($this->adjective().' '.$this->noun());
    }

    /** An artist whose name holds a comma, which Exportify writes as "\,". */
    public function commaArtist(): SampleArtist
    {
        return new SampleArtist($this->invented().', the '.Words::titleCase($this->noun()), Rhythm::Stillness, 0);
    }

    /** @return non-empty-list<SampleArtist> the main artist, now and then with a featured one */
    private function credits(Rhythm $rhythm): array
    {
        $main = $this->artist($rhythm);
        if (!$this->dice->chance(0.2)) {
            return [$main];
        }
        $featured = $this->artist();

        return $featured === $main ? [$main] : [$main, $featured];
    }

    /**
     * Now and then a remix by another artist, who is credited too, or another version of the track.
     *
     * @param non-empty-list<SampleArtist> $credited
     *
     * @return array{string, non-empty-list<SampleArtist>}
     */
    private function remixed(string $title, array $credited): array
    {
        if ($this->dice->chance(0.08)) {
            $remixer = $this->artist();
            $name = \sprintf('%s - %s %s', $title, $remixer->name, $this->dice->pick(['Remix', 'Rework', 'Edit']));

            return [$name, \in_array($remixer, $credited, true) ? $credited : [...$credited, $remixer]];
        }

        return [$this->dice->chance(0.04) ? $title.' - '.$this->dice->pick(Words::REMIX_KINDS) : $title, $credited];
    }

    /**
     * Key, BPM and energy, or none (about 3% of the tracks): Spotify found no key and tempo.
     *
     * @return array{?string, ?float, ?float}
     */
    private function features(Rhythm $rhythm, bool $always): array
    {
        if (!$always && $this->dice->chance(self::WITHOUT_FEATURES)) {
            return [null, null, null];
        }
        $energy = $this->dice->decimal(...$rhythm->energy());
        $key = $this->dice->int(1, 12).($this->dice->chance(0.5) ? 'A' : 'B');

        return [$key, $this->dice->decimal(...$rhythm->tempo()), $energy];
    }

    /**
     * A release at least two weeks before $latest and at most nine years, as Spotify writes it: mostly a day, now and
     * then only a year or a month.
     *
     * @return array{int, string}
     */
    private function releaseBefore(int $latest): array
    {
        $time = $latest - $this->dice->int(14 * self::DAY, 9 * self::YEAR);

        return [$time, gmdate($this->dice->weighted(['Y-m-d', 'Y', 'Y-m'], [95, 4, 1]), $time)];
    }

    /** XX is a country code nobody has, so no made-up ISRC is a real one. */
    private function isrc(int $year): string
    {
        do {
            $code = \sprintf('XX%s%02d%05d', $this->dice->characters(self::ISRC_REGISTRANT, 3), $year % 100, $this->dice->int(0, 99_999));
        } while (isset($this->isrcs[$code]));
        $this->isrcs[$code] = true;

        return $code;
    }

    private function artistName(): string
    {
        return $this->dice->weighted([
            fn (): string => $this->invented().' '.$this->invented(),
            fn (): string => $this->invented(2, 4),
            fn (): string => Words::titleCase($this->adjective().' '.$this->noun()),
            fn (): string => 'The '.Words::titleCase($this->adjective().' '.Words::plural($this->noun())),
            fn (): string => $this->invented().' '.$this->dice->pick(Words::ENSEMBLES),
            fn (): string => $this->invented(2, 2).' & '.$this->invented(2, 2),
            fn (): string => strtolower($this->invented()),
            fn (): string => Words::titleCase($this->noun().' '.$this->noun()),
        ], [30, 18, 12, 5, 8, 6, 5, 6])();
    }

    private function title(): string
    {
        return $this->dice->weighted([
            fn (): string => Words::titleCase($this->noun()),
            fn (): string => Words::titleCase($this->adjective().' '.$this->noun()),
            fn (): string => Words::titleCase($this->noun().' '.$this->noun()),
            fn (): string => Words::titleCase($this->dice->pick(Words::VERBS).' '.$this->dice->pick(Words::PREPOSITIONS).' the '.$this->noun()),
            fn (): string => Words::titleCase($this->noun()).' of the '.Words::titleCase(Words::plural($this->noun())),
            fn (): string => ucfirst($this->dice->pick(Words::FINNISH)),
            fn (): string => ucfirst($this->dice->pick(Words::FINNISH).' ja '.$this->dice->pick(Words::FINNISH)),
            fn (): string => $this->invented(2, 4),
            fn (): string => Words::titleCase($this->dice->pick(Words::VERBS)).', '.Words::titleCase($this->dice->pick(Words::VERBS)),
        ], [14, 20, 8, 10, 6, 8, 3, 10, 2])();
    }

    /** A name of two to three (or $min to $max) invented syllables: "Selirami", "Kova". */
    private function invented(int $min = 2, int $max = 3): string
    {
        $syllables = [];
        for ($count = $this->dice->int($min, $max); \count($syllables) < $count;) {
            $syllables[] = $this->dice->pick(Words::SYLLABLES);
        }

        return ucfirst(implode('', $syllables));
    }

    private function noun(): string
    {
        return $this->dice->pick(Words::NOUNS);
    }

    private function adjective(): string
    {
        return $this->dice->pick(Words::ADJECTIVES);
    }
}
