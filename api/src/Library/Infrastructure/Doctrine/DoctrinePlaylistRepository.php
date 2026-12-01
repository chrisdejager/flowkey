<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine;

use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrinePlaylistRepository implements PlaylistRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function nextId(): PlaylistId
    {
        // Time-ordered (UUIDv7): new rows land at the end of the primary key index.
        return PlaylistId::fromString(Uuid::v7()->toRfc4122());
    }

    public function get(UserId $user, PlaylistId $id): Playlist
    {
        return $this->entityManager->getRepository(Playlist::class)->findOneBy(['id' => $id, 'userId' => $user])
            ?? throw new UnknownPlaylist($id);
    }

    public function byReference(UserId $user, PlaylistReference $reference): ?Playlist
    {
        return $this->entityManager->getRepository(Playlist::class)->findOneBy([
            'userId' => $user,
            'reference.source' => $reference->source,
            'reference.externalId' => $reference->externalId,
        ]);
    }

    public function save(Playlist $playlist): void
    {
        $this->entityManager->persist($playlist);
        $this->entityManager->flush();
    }

    public function forgetLoaded(): void
    {
        $this->entityManager->clear();
    }
}
