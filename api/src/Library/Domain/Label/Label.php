<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\LabelId;
use App\Library\Domain\PlaylistId;
use App\Shared\Domain\UserId;

/**
 * A name the DJ defines to classify tracks (Flowing, Staccato, …), fed by one or more of their playlists: a track has
 * the label when it is in one of them. Only the links live here; which tracks that makes is the read side's join.
 */
final class Label
{
    /** Doctrine's optimistic lock (Mapping/Label.Label.orm.xml); no domain method touches it. */
    private int $version = 0;

    /**
     * A plain list in the domain; Doctrine swaps in its own collection when it saves or loads the label. So only
     * iterate it, append to it or unset one link; never replace it (Doctrine would delete every row).
     *
     * @var array<int, LabelLink>|(\ArrayAccess<int|null, LabelLink>&\Traversable<int, LabelLink>)
     */
    private array|\ArrayAccess $links = [];

    private function __construct(
        private readonly LabelId $id,
        private readonly UserId $userId,
        private readonly LabelName $name,
        private readonly int $sortOrder,
    ) {
    }

    /** @param int $sortOrder the DJ's place among the labels, 0 first */
    public static function create(LabelId $id, UserId $user, LabelName $name, int $sortOrder): self
    {
        if ($sortOrder < 0) {
            throw new InvalidValue(\sprintf('A label has a place of 0 or more, got %d.', $sortOrder));
        }

        return new self($id, $user, $name, $sortOrder);
    }

    /** Idempotent: a playlist already linked stays linked once. */
    public function link(PlaylistId $playlist): void
    {
        if (!$this->isLinked($playlist)) {
            $this->links[] = new LabelLink($this, $playlist);
        }
    }

    /** Idempotent: a playlist that is not linked stays unlinked. */
    public function unlink(PlaylistId $playlist): void
    {
        foreach ($this->links as $key => $link) {
            if ($link->playlist()->toString() === $playlist->toString()) {
                unset($this->links[$key]); // orphan removal deletes the row
            }
        }
    }

    /** @return list<PlaylistId> in the order they were linked */
    public function playlists(): array
    {
        $playlists = [];
        foreach ($this->links as $link) {
            $playlists[] = $link->playlist();
        }

        return $playlists;
    }

    public function id(): LabelId
    {
        return $this->id;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function name(): LabelName
    {
        return $this->name;
    }

    public function sortOrder(): int
    {
        return $this->sortOrder;
    }

    /** 0 until the first save; every save that changes the label increments it. */
    public function version(): int
    {
        return $this->version;
    }

    private function isLinked(PlaylistId $playlist): bool
    {
        foreach ($this->links as $link) {
            if ($link->playlist()->toString() === $playlist->toString()) {
                return true;
            }
        }

        return false;
    }
}
