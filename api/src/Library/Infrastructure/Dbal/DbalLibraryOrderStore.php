<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Sync\LibraryOrderStore;
use App\Library\Domain\PlaylistReference;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

/** The place as playlist.source_position. */
final readonly class DbalLibraryOrderStore implements LibraryOrderStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function place(UserId $user, PlaylistReference $playlist, int $place): void
    {
        $this->connection->executeStatement(
            'UPDATE playlist SET source_position = :place WHERE user_id = :user AND source = :source AND external_id = :external',
            ['place' => $place, 'user' => $user->toString(), 'source' => $playlist->source->value, 'external' => $playlist->externalId],
        );
    }
}
