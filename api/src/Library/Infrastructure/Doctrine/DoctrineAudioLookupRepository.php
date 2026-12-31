<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine;

use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The one row of audio_lookup (its migration inserts it). It is read anew under a row lock every time: the worker and
 * php both change it, so the copy this process holds may be old.
 */
final readonly class DoctrineAudioLookupRepository implements AudioLookupRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(): AudioLookup
    {
        $lookup = $this->entityManager->find(AudioLookup::class, AudioLookup::ID) ?? throw new \LogicException('The audio_lookup row is missing: run the migrations.');
        $this->entityManager->refresh($lookup, LockMode::PESSIMISTIC_WRITE);

        return $lookup;
    }

    public function save(AudioLookup $lookup): void
    {
        $this->entityManager->persist($lookup);
        $this->entityManager->flush();
    }
}
