<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;

/** A made-up playlist while the library is built: its id (as Exportify names its file), its name and its tracks. */
final readonly class SamplePlaylist
{
    /** @param list<SampleRow> $rows in playlist order */
    public function __construct(public string $id, public string $name, public bool $editable, public array $rows)
    {
    }

    /** This playlist with its first row without Added At, as Spotify has some rows of old playlists. */
    public function withoutFirstAddedAt(): self
    {
        $rows = $this->rows;
        if (isset($rows[0])) {
            $rows[0] = new SampleRow($rows[0]->track, null);
        }

        return new self($this->id, $this->name, $this->editable, $rows);
    }

    public function toFakePlaylist(): FakePlaylist
    {
        $items = self::items($this->rows);

        return new FakePlaylist($this->id, $this->name, $this->editable, FakePlaylist::snapshotOf($items), $items);
    }

    /**
     * @param list<SampleRow> $rows
     *
     * @return list<FakeItem>
     */
    public static function items(array $rows): array
    {
        return array_map(
            static fn (SampleRow $row): FakeItem => new FakeItem($row->track->id, null === $row->addedAt ? null : gmdate(\DATE_ATOM, $row->addedAt)),
            $rows,
        );
    }
}
