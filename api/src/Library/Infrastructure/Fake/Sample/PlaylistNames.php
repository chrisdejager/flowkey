<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

/**
 * Names of the DJ's small playlists, as messy as a real DJ's: dates in every format, "(1)" copies, warm-ups, backup
 * lists, Finnish and English words, Camelot notes. A playlist's id in the fake source is its name as Exportify names
 * the file (spaces and dots become underscores), and its name is read back from that id, as ExportifyImporter's
 * manifest had it.
 */
final readonly class PlaylistNames
{
    private const int DAY = 86_400;

    public function __construct(private Dice $dice)
    {
    }

    /** "10_1_2025" → "10.1.2025"; "warming_up_ (1)" → "Warming up  (1)". */
    public static function nameOf(string $id): string
    {
        return 1 === preg_match('/^\d{1,2}_\d{1,2}_\d{4}$/D', $id) ? str_replace('_', '.', $id) : ucfirst(trim(str_replace('_', ' ', $id)));
    }

    /** The id of a name as the DJ typed it: "warming up 3.4" → "warming_up_3_4". */
    public static function idOf(string $typed): string
    {
        return str_replace([' ', '.'], '_', $typed);
    }

    /**
     * A small playlist's id, and the moment (seconds) its tracks were added around.
     *
     * @return array{string, int}
     */
    public function next(): array
    {
        $time = $this->dice->int((int) gmmktime(0, 0, 0, 1, 1, 2016), (int) gmmktime(0, 0, 0, 11, 20, 2026));
        $typed = $this->typed($time);
        // Now and then a copy ("(1)") or a name typed with a space at the end, which leaves "_" in the id.
        $copy = $this->dice->chance(0.08) ? \sprintf(' (%d)', $this->dice->int(1, 9)) : '';
        $trailing = '' === $copy && $this->dice->chance(0.04) ? ' ' : '';

        return [self::idOf($typed.$trailing).$copy, $time - $this->dice->int(0, 6) * self::DAY];
    }

    private function typed(int $time): string
    {
        [$d, $m, $yyyy] = array_map(intval(...), explode(' ', gmdate('j n Y', $time)));
        $dm = $this->dice->weighted(
            [\sprintf('%d %d', $d, $m), \sprintf('%d %d %02d', $d, $m, $yyyy % 100), \sprintf('%d %d %d', $d, $m, $yyyy), \sprintf('%02d %02d %02d', $d, $m, $yyyy % 100)],
            [10, 4, 5, 1],
        );
        $n = $this->dice->int(1, 9);
        $month = Words::MONTHS[$m - 1] ?? '';

        return $this->dice->weighted([
            static fn (): string => \sprintf('%d.%d.%d', $d, $m, $yyyy),
            static fn (): string => \sprintf('%d %d', $d, $m),
            fn (): string => $this->dice->pick(Words::WARM_UPS).' '.$dm,
            fn (): string => $this->dice->pick(Words::DANCES).' '.$dm,
            fn (): string => $this->dice->pick(Words::WORK_WORDS).' '.$dm,
            fn (): string => $dm.' '.$this->dice->pick(Words::WORK_WORDS),
            fn (): string => \sprintf('%s %d %d %d worklist', $this->dice->pick(Words::DANCES), $d, $m, $yyyy),
            fn (): string => $this->dice->pick(Words::WARM_UPS).' '.$this->dice->pick([...Words::WORK_WORDS, 'list']),
            fn (): string => $this->dice->pick(Words::WARM_UPS).' vara '.$this->dice->pick(['a', 'b', 'c']),
            fn (): string => $this->dice->pick(Words::MOODS),
            fn (): string => $this->dice->pick(Words::MOODS).' '.$yyyy,
            fn (): string => $this->dice->pick(Words::MOODS).' '.$n,
            $this->camelotNote(...),
            fn (): string => $this->dice->pick(Words::RHYTHM_SHORT).' '.$n,
            fn (): string => $this->dice->pick(Words::RHYTHM_SHORT).$n,
            fn (): string => $this->dice->pick(Words::RHYTHM_SHORT).' '.$yyyy,
            fn (): string => \sprintf('%s %s %d', $this->dice->pick(Words::DANCES), $month, $d),
            static fn (): string => $month.' '.$yyyy,
            fn (): string => $this->dice->pick(Words::ADJECTIVES).' '.$this->dice->pick(Words::NOUNS),
            fn (): string => \sprintf('the %s of the %s', $this->dice->pick(Words::NOUNS), $this->dice->pick(Words::NOUNS)),
            static fn (): string => \sprintf('%d nr %d', $yyyy, $n),
        ], [6, 5, 12, 10, 4, 3, 3, 3, 2, 10, 4, 4, 1.5, 3, 2, 2, 3, 2, 5, 2, 2])();
    }

    /** "7b - f major - bright patient morning": the right key name for its Camelot code. */
    private function camelotNote(): string
    {
        $camelot = $this->dice->int(1, 12);
        $minor = $this->dice->chance(0.5);
        $moods = implode(' ', \array_slice($this->dice->shuffled(Words::KEY_MOODS), 0, 3));

        return \sprintf('%d%s - %s - %s', $camelot, $minor ? 'a' : 'b', ($minor ? Words::MINOR_KEYS : Words::MAJOR_KEYS)[$camelot - 1] ?? '', $moods);
    }
}
