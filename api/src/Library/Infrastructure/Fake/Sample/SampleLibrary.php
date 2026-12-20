<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;

/**
 * The made-up library the fake source is seeded with (`flowkey:fake-source:seed` without a directory): nobody's music,
 * shaped like a real Ecstatic Dance DJ's library. Made from a fixed seed, so every stack, preview and screenshot shows
 * the same library and a bug can be replayed; another seed makes another library of the same shape.
 *
 * The shape: 300 Liked songs over 2014–2026; seven Friday sets of 30–75 tracks, each a wave (Flowing, Staccato, Chaos,
 * Lyrical, Stillness) whose tracks come mostly from her ten rhythm playlists of 2025 and 2026 (40–170 tracks, 2026
 * keeps the favourites of 2025), so tracks recur and a handful of artists dominate; three followed playlists of other
 * curators and 138 small ones with messy names, ten of them read-only: 158, plus the greyed-rows set (159, 13
 * read-only). Cases on purpose: a track twice in the cases set (12.9.2025), a second Spotify id of a recording from a
 * rhythm playlist in that set and one in the Liked songs, a row without Added At, a title with a comma and two
 * artists, a track with a key but no BPM, an artist with a comma in the name, about 3% without key and BPM; and the
 * greyed-rows set with a local file, an episode and a track Spotify removed between seven tracks of the cases set.
 */
final class SampleLibrary
{
    public const int SEED = 20261220;
    public const string GREYED_SET = 'perjantaitanssit_26_9_2025';
    public const string CASES_SET = '12_9_2025';
    private const string GREYED_NAME = 'Perjantaitanssit 26.9.2025';
    private const array SET_DATES = [[2025, 1, 10], [2025, 1, 17], [2025, 4, 11], [2025, 9, 5], [2025, 9, 12], [2025, 9, 19], [2026, 1, 23]];
    private const int LIKED_SONGS = 300;
    private const int FOLLOWED = 3;
    private const int OTHERS = 138;
    private const int OTHERS_READ_ONLY = 10;
    private const int DAY = 86_400;
    private const int HOUR = 3_600;

    private readonly Dice $dice;
    private readonly Catalogue $music;
    private readonly PlaylistNames $names;

    /** @var array<int, array<string, list<SampleTrack>>> her rhythm playlists' tracks, by year and rhythm */
    private array $pools = [];

    /** @var array<string, list<SampleTrack>> the cases placed in the rhythm playlists of 2025 and in the cases set */
    private array $seeded = [];

    private function __construct(int $seed)
    {
        $this->dice = new Dice($seed);
        $this->music = new Catalogue($this->dice);
        $this->names = new PlaylistNames($this->dice);
    }

    public static function madeUp(): FakeSourceState
    {
        return self::build(self::SEED);
    }

    public static function build(int $seed): FakeSourceState
    {
        return new self($seed)->state();
    }

    private function state(): FakeSourceState
    {
        $this->seedCases();
        $rhythm = $this->rhythmPlaylists();
        $sets = array_map($this->set(...), self::SET_DATES);
        $core = self::uniqueTracks([...$rhythm, ...$sets]);
        $followed = $this->followed($core);
        $others = $this->others($core, [...$sets, ...$rhythm, ...$followed]);
        $liked = $this->likedSongs($core);
        $playlists = [...$sets, ...$rhythm, ...$followed, ...$others];

        return new FakeSourceState(
            [...array_map(static fn (SamplePlaylist $playlist): FakePlaylist => $playlist->toFakePlaylist(), $playlists), $this->greyedSet($sets)],
            array_map(static fn (SampleTrack $track): FakeTrack => $track->toFakeTrack(), self::uniqueTracks([$liked, ...$playlists])),
            SamplePlaylist::items($liked->rows),
        );
    }

    /** The cases the previews show: a title with a comma and two artists, a track without BPM, an artist with a comma. */
    private function seedCases(): void
    {
        $early2025 = self::day(2025, 2, 1);
        $first = $this->music->artist(Rhythm::Staccato);
        do {
            $second = $this->music->artist();
        } while ($second === $first);
        $this->seeded = [
            Rhythm::Staccato->value => [$this->music->track(Rhythm::Staccato, $early2025, $this->music->commaTitle(), [$first, $second], true)],
            Rhythm::Flowing->value => [$this->music->track(Rhythm::Flowing, $early2025, withFeatures: true)->withoutBpm()],
            Rhythm::Stillness->value => [$this->music->track(Rhythm::Stillness, $early2025, artists: [$this->music->commaArtist(), $this->music->artist(Rhythm::Stillness)])],
        ];
    }

    /** @return list<SamplePlaylist> the five rhythms of 2025 and of 2026, by id */
    private function rhythmPlaylists(): array
    {
        $years = [2025 => [self::day(2025, 1, 2), self::day(2025, 12, 30)], 2026 => [self::day(2026, 1, 2), self::day(2026, 11, 25)]];
        $playlists = [];
        foreach ($years as $year => [$from, $to]) {
            foreach (Rhythm::cases() as $rhythm) {
                $tracks = $this->rhythmTracks($year, $rhythm, $from, $to);
                $this->pools[$year][$rhythm->value] = $tracks;
                $rows = array_map(fn (SampleTrack $track): SampleRow => new SampleRow($track, $this->addedIn($track, $from, $to)), $tracks);
                usort($rows, static fn (SampleRow $a, SampleRow $b): int => $a->addedAt <=> $b->addedAt);
                $id = strtolower($rhythm->value).'_'.$year;
                $playlists[] = new SamplePlaylist($id, PlaylistNames::nameOf($id), true, $rows);
            }
        }
        usort($playlists, static fn (SamplePlaylist $a, SamplePlaylist $b): int => strcmp($a->id, $b->id));

        return $playlists;
    }

    /** @return list<SampleTrack> 2026 keeps her favourites of 2025 and a few more; 2025 holds the cases */
    private function rhythmTracks(int $year, Rhythm $rhythm, int $from, int $to): array
    {
        $tracks = 2026 === $year
            ? array_values(array_filter($this->dice->shuffled($this->pools[2025][$rhythm->value] ?? []), fn (SampleTrack $track): bool => $track->favourite || $this->dice->chance(0.15)))
            : $this->seeded[$rhythm->value] ?? [];
        $size = max($this->dice->int(45, 165), \count($tracks) + 10);
        while (\count($tracks) < $size) {
            $tracks[] = $this->music->track($rhythm, $this->dice->int($from, $to));
        }

        return $tracks;
    }

    /**
     * A Friday set: a wave of the five rhythms, three quarters of each part from her rhythm playlists (favourites five
     * times as likely), the energy rising to the peak and sinking after it. The cases set holds a second id of a
     * recording, the seeded cases and a track twice.
     *
     * @param array{int, int, int} $date
     */
    private function set(array $date): SamplePlaylist
    {
        [$year, $month, $day] = $date;
        $time = self::day($year, $month, $day);
        $id = \sprintf('%d_%d_%d', $day, $month, $year);
        $cases = self::CASES_SET === $id;
        // 32–72 tracks, so the rounding of the parts and the cases set's duplicate stay within 30–75.
        $size = $this->dice->int(32, 72);
        $tracks = [];
        $used = [];
        $lyricalStart = 0;
        $twin = null;
        foreach (Rhythm::cases() as $rhythm) {
            $pool = [...$this->pools[$year][$rhythm->value] ?? [], ...(2026 === $year ? $this->pools[2025][$rhythm->value] ?? [] : [])];
            $lyricalStart = Rhythm::Lyrical === $rhythm ? \count($tracks) : $lyricalStart;
            $segment = $cases ? $this->setCases($rhythm, $pool, $time, $used, $twin) : [];
            $tracks = [...$tracks, ...$this->segment($rhythm, $pool, $time, (int) round($size * $rhythm->share()), $segment, $used)];
        }
        if (null !== $twin) {
            $tracks = self::withDuplicate($tracks, $lyricalStart, $twin);
        }
        $rows = array_map(fn (SampleTrack $track): SampleRow => new SampleRow($track, $this->atTime($time - $this->dice->int(1, 7) * self::DAY)), $tracks);

        return new SamplePlaylist($id, PlaylistNames::nameOf($id), true, $rows);
    }

    /**
     * The cases set's start of a part: in Lyrical the same recording as in her rhythm playlist under a second id, and
     * the seeded cases of the part's rhythm.
     *
     * @param list<SampleTrack>   $pool
     * @param array<string, true> $used
     *
     * @return list<SampleTrack>
     */
    private function setCases(Rhythm $rhythm, array $pool, int $time, array &$used, ?SampleTrack &$twin): array
    {
        $segment = $this->seeded[$rhythm->value] ?? [];
        if (Rhythm::Lyrical === $rhythm) {
            $original = $this->known(array_values(array_filter($pool, static fn (SampleTrack $track): bool => $track->hasFeatures())), $time, []);
            $twin = $this->music->twin($original ?? throw new \LogicException('No track to make a second id of.'));
            $used[$original->id] = true;
            $segment = [$twin];
        }
        foreach ($segment as $track) {
            $used[$track->id] = true;
        }

        return $segment;
    }

    /**
     * @param list<SampleTrack>   $pool
     * @param list<SampleTrack>   $segment the part's start
     * @param array<string, true> $used    the tracks in the set so far
     *
     * @return list<SampleTrack> the part, by energy
     */
    private function segment(Rhythm $rhythm, array $pool, int $time, int $count, array $segment, array &$used): array
    {
        while (\count($segment) < $count) {
            $track = ($this->dice->chance(0.75) ? $this->known($pool, $time, $used) : null) ?? $this->music->track($rhythm, $time - 7 * self::DAY);
            $segment[] = $track;
            $used[$track->id] = true;
        }
        $direction = $rhythm->rises() ? 1 : -1;
        usort($segment, static fn (SampleTrack $a, SampleTrack $b): int => $direction * (($a->energy ?? 0.5) <=> ($b->energy ?? 0.5)));

        return $segment;
    }

    /**
     * A track she added twice by mistake: the first of the Lyrical part after the twin, again three places later.
     *
     * @param list<SampleTrack> $tracks
     *
     * @return list<SampleTrack>
     */
    private static function withDuplicate(array $tracks, int $lyricalStart, SampleTrack $twin): array
    {
        foreach (\array_slice($tracks, $lyricalStart, preserve_keys: true) as $at => $track) {
            if ($track !== $twin) {
                array_splice($tracks, $at + 3, 0, [$track]);

                return $tracks;
            }
        }

        return $tracks;
    }

    /**
     * @param list<SampleTrack> $core
     *
     * @return list<SamplePlaylist>
     */
    private function followed(array $core): array
    {
        return array_map(function (string $name) use ($core): SamplePlaylist {
            $id = PlaylistNames::idOf(strtolower($name));
            $since = $this->dice->int(self::day(2020, 1, 1), self::day(2025, 6, 1));

            return new SamplePlaylist($id, PlaylistNames::nameOf($id), false, $this->fill(40, $since, 0.2, $core));
        }, \array_slice(Words::CURATED, 0, self::FOLLOWED));
    }

    /**
     * Her many small playlists, by id, the first ten read-only (other curators'); no two with the same name, and none
     * named as one of $before or the greyed-rows set. The oldest has a row without Added At.
     *
     * @param list<SampleTrack>    $core
     * @param list<SamplePlaylist> $before
     *
     * @return list<SamplePlaylist>
     */
    private function others(array $core, array $before): array
    {
        $taken = array_fill_keys([strtolower(self::GREYED_NAME), strtolower(PlaylistNames::nameOf(self::GREYED_SET))], true);
        foreach ($before as $playlist) {
            $taken[strtolower($playlist->name)] = true;
        }
        $others = [];
        while (\count($others) < self::OTHERS) {
            $readOnly = \count($others) < self::OTHERS_READ_ONLY;
            [$id, $time] = $readOnly ? $this->curated(\count($others)) : $this->names->next();
            $name = PlaylistNames::nameOf($id);
            if (!isset($taken[strtolower($name)])) {
                $taken[strtolower($name)] = true;
                $others[] = new SamplePlaylist($id, $name, !$readOnly, $this->fill($this->dice->chance(0.6) ? 8 : $this->dice->int(1, 7), $time, 0.45, $core));
            }
        }
        usort($others, static fn (SamplePlaylist $a, SamplePlaylist $b): int => strcmp($a->id, $b->id));

        return self::withoutOldestAddedAt($others);
    }

    /** @return array{string, int} a read-only playlist of another curator: its id and when its tracks were added */
    private function curated(int $n): array
    {
        return [PlaylistNames::idOf(strtolower(Words::CURATED[self::FOLLOWED + $n] ?? '')), $this->dice->int(self::day(2015, 1, 1), self::day(2026, 7, 1))];
    }

    /**
     * @param list<SamplePlaylist> $others
     *
     * @return list<SamplePlaylist> the oldest of her own with more than one row has no Added At on its first row
     */
    private static function withoutOldestAddedAt(array $others): array
    {
        $oldest = null;
        foreach ($others as $at => $playlist) {
            if ($playlist->editable && \count($playlist->rows) > 1 && (null === $oldest || $playlist->rows[0]->addedAt < $others[$oldest]->rows[0]->addedAt)) {
                $oldest = $at;
            }
        }
        if (null !== $oldest) {
            $others[$oldest] = $others[$oldest]->withoutFirstAddedAt();
        }

        return array_values($others);
    }

    /** @param list<SampleTrack> $core */
    private function likedSongs(array $core): SamplePlaylist
    {
        $from = self::day(2014, 2, 3);
        $to = self::day(2026, 11, 20);
        $withFeatures = array_values(array_filter($core, static fn (SampleTrack $track): bool => $track->hasFeatures()));
        $used = [];
        $rows = [];
        for ($i = 0; $i < self::LIKED_SONGS; ++$i) {
            $time = $from + intdiv($i * ($to - $from), self::LIKED_SONGS - 1);
            $track = $this->dice->chance(0.4) ? $this->known($core, $time, $used) : null;
            if (200 === $i) {
                // One more recording under a second id: she liked the album version of a track she has.
                $track = $this->music->twin($this->known($withFeatures, $time, []) ?? throw new \LogicException('No track to make a second id of.'));
            }
            $track ??= $this->music->track($this->music->rhythm(), $time);
            $used[$track->id] = true;
            $rows[] = new SampleRow($track, $time + $this->dice->int(0, 20 * self::HOUR));
        }

        return new SamplePlaylist('liked_songs', 'Liked Songs', true, $rows);
    }

    /**
     * The set an export cannot hold: seven tracks of the cases set with a local file, an episode and a track Spotify
     * removed, each between two of them (slice 8's greyed rows).
     *
     * @param list<SamplePlaylist> $sets
     */
    private function greyedSet(array $sets): FakePlaylist
    {
        $cases = array_find($sets, static fn (SamplePlaylist $set): bool => self::CASES_SET === $set->id) ?? throw new \LogicException('No cases set.');
        $ids = array_values(array_unique(array_map(static fn (SampleRow $row): string => $row->track->id, $cases->rows)));
        $track = static fn (int $n): FakeItem => new FakeItem($ids[$n] ?? throw new \LogicException('The cases set is too short.'));
        $items = [
            $track(0),
            FakeItem::localFile('Opening words (voice memo)', 'Fixture DJ'),
            $track(1),
            $track(2),
            FakeItem::episode('Arriving in the body: a short guided breath', 'Moving Stillness'),
            $track(3),
            $track(4),
            FakeItem::unavailable(),
            $track(5),
            $track(6),
        ];

        return new FakePlaylist(self::GREYED_SET, self::GREYED_NAME, true, FakePlaylist::snapshotOf($items), $items);
    }

    /**
     * $count rows from $time on, a day or less apart; $mix is the share of tracks she already has.
     *
     * @param list<SampleTrack> $core
     *
     * @return list<SampleRow>
     */
    private function fill(int $count, int $time, float $mix, array $core): array
    {
        $used = [];
        $tracks = [];
        while (\count($tracks) < $count) {
            $track = ($this->dice->chance($mix) ? $this->known($core, $time, $used) : null) ?? $this->music->track($this->music->rhythm(), $time);
            $used[$track->id] = true;
            $tracks[] = $track;
        }
        $day = $time;

        return array_map(function (SampleTrack $track) use (&$day): SampleRow {
            $day += $this->dice->int(0, 1) * self::DAY;

            return new SampleRow($track, $this->atTime($day));
        }, $tracks);
    }

    /**
     * A track she already has, released a day before $time, not in $used; favourites more likely: a DJ plays her
     * classics again.
     *
     * @param list<SampleTrack>   $tracks
     * @param array<string, true> $used
     */
    private function known(array $tracks, int $time, array $used): ?SampleTrack
    {
        $fitting = array_values(array_filter($tracks, static fn (SampleTrack $track): bool => $track->released < $time - self::DAY && !isset($used[$track->id])));

        return [] === $fitting ? null : $this->dice->weighted($fitting, array_map(static fn (SampleTrack $track): int => $track->favourite ? 5 : 1, $fitting));
    }

    /** A moment between $from and $to, after the track came out. */
    private function addedIn(SampleTrack $track, int $from, int $to): int
    {
        $start = max($from, $track->released + self::DAY);

        return $this->atTime($start + $this->dice->int(0, max(0, $to - $start)));
    }

    /** A moment of the day that starts at $day, between 8:00 and 23:00. */
    private function atTime(int $day): int
    {
        return $day + $this->dice->int(8 * self::HOUR, 23 * self::HOUR);
    }

    private static function day(int $year, int $month, int $day): int
    {
        return (int) gmmktime(0, 0, 0, $month, $day, $year);
    }

    /**
     * @param list<SamplePlaylist> $playlists
     *
     * @return list<SampleTrack> every track once, in order of first appearance
     */
    private static function uniqueTracks(array $playlists): array
    {
        $tracks = [];
        foreach ($playlists as $playlist) {
            foreach ($playlist->rows as $row) {
                $tracks[$row->track->id] ??= $row->track;
            }
        }

        return array_values($tracks);
    }
}
