<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine;

use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Library\Domain\LibraryRead\ReadState;
use App\Library\Domain\LibraryRead\UnknownLibraryRead;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * Reads and updates go through the ORM; the listing a read keeps while it runs (DbalLibraryReadListing) goes when it is
 * saved finished. A new read is inserted with plain SQL, because the partial unique index
 * sync_run_active decides whether it may exist: ON CONFLICT DO NOTHING makes a second one a no-op without an error
 * that would close the entity manager.
 */
final readonly class DoctrineLibraryReadRepository implements LibraryReadRepository
{
    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    public function nextId(): LibraryReadId
    {
        return LibraryReadId::fromString(Uuid::v7()->toRfc4122());
    }

    public function get(LibraryReadId $id): LibraryRead
    {
        return $this->entityManager()->find(LibraryRead::class, $id) ?? throw new UnknownLibraryRead($id);
    }

    public function getLocked(LibraryReadId $id): LibraryRead
    {
        // Its properties are readonly, so the copy this process holds is let go (every save flushed it) instead of refreshed.
        $entityManager = $this->entityManager();
        $entityManager->detach($this->get($id));

        $read = $entityManager->find(LibraryRead::class, $id, LockMode::PESSIMISTIC_WRITE);
        \assert($read instanceof LibraryRead, 'get() found it in this transaction');

        return $read;
    }

    public function add(LibraryRead $read): bool
    {
        $inserted = $this->entityManager()->getConnection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at)
            VALUES (:id, :user, :trigger, :state, :queued, :updated)
            ON CONFLICT DO NOTHING
            SQL, [
            'id' => $read->id()->toString(),
            'user' => $read->userId()->toString(),
            'trigger' => $read->trigger()->value,
            'state' => $read->state()->value,
            'queued' => $read->queuedAt(),
            'updated' => $read->updatedAt(),
        ], ['queued' => Types::DATETIMETZ_IMMUTABLE, 'updated' => Types::DATETIMETZ_IMMUTABLE]);

        return 1 === $inserted;
    }

    /** @phpstan-impure */
    public function active(UserId $user): ?LibraryRead
    {
        $active = $this->entityManager()->createQuery(\sprintf(
            'SELECT r FROM %s r WHERE r.userId = :user AND r.state IN (:active)', LibraryRead::class,
        ))->setParameter('user', $user->toString())
            ->setParameter('active', [ReadState::Queued->value, ReadState::Running->value, ReadState::Waiting->value])
            ->getOneOrNullResult();
        \assert(null === $active || $active instanceof LibraryRead);

        return $active;
    }

    public function latest(UserId $user): ?LibraryRead
    {
        $latest = $this->entityManager()->createQuery(\sprintf(
            'SELECT r FROM %s r WHERE r.userId = :user ORDER BY r.queuedAt DESC, r.id DESC', LibraryRead::class,
        ))->setParameter('user', $user->toString())
            ->setMaxResults(1)
            ->getOneOrNullResult();
        \assert(null === $latest || $latest instanceof LibraryRead);

        return $latest;
    }

    public function hasFinishedOnce(UserId $user): bool
    {
        return true === $this->entityManager()->getConnection()->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM sync_run WHERE user_id = :user AND state = :done)',
            ['user' => $user->toString(), 'done' => ReadState::Done->value],
        );
    }

    /**
     * A finished read keeps no listing: its rows of sync_run_playlist go once it is saved done or failed, in the same
     * transaction as the read.
     */
    public function save(LibraryRead $read): void
    {
        $entityManager = $this->entityManager();
        $entityManager->getConnection()->transactional(static function (Connection $connection) use ($entityManager, $read): void {
            $entityManager->persist($read);
            $entityManager->flush();
            if ($read->isFinished()) {
                $connection->executeStatement('DELETE FROM sync_run_playlist WHERE sync_run_id = :read', ['read' => $read->id()->toString()]);
            }
        });
    }

    /**
     * A read that failed on a database error closed the entity manager; a fresh one still records that it failed, so
     * the read does not stay running and block the next one.
     */
    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->doctrine->getManager();
        if ($entityManager instanceof EntityManagerInterface && $entityManager->isOpen()) {
            return $entityManager;
        }
        $entityManager = $this->doctrine->resetManager();
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
