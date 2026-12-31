<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

/**
 * What the DJ calls a playlist the DJ makes in Flowkey: trimmed, 1 to 100 characters on one line. A playlist that comes from the source
 * keeps the name it has there, whatever that is (Playlist::fromSource).
 */
final readonly class PlaylistName
{
    private const int MAX_LENGTH = 100;

    public string $value;

    /** @throws InvalidPlaylistName */
    public function __construct(string $value)
    {
        $value = mb_trim($value);
        // A control character is nothing the DJ typed, and the index cannot hold a NUL: refused before the source makes it.
        if ('' === $value || mb_strlen($value) > self::MAX_LENGTH || 1 === preg_match('/\p{Cc}/u', $value)) {
            throw new InvalidPlaylistName();
        }
        $this->value = $value;
    }
}
