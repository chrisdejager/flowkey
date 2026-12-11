<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine;

use App\Library\Domain\BpmCorrection\BpmCorrection;
use App\Library\Domain\BpmCorrection\BpmCorrectionRepository;
use App\Library\Domain\RecordingId;
use App\Library\Domain\UserId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineBpmCorrectionRepository implements BpmCorrectionRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function find(UserId $user, RecordingId $recording): ?BpmCorrection
    {
        return $this->entityManager->find(BpmCorrection::class, ['userId' => $user, 'recordingId' => $recording]);
    }

    public function save(BpmCorrection $correction): void
    {
        $this->entityManager->persist($correction);
        $this->entityManager->flush();
    }

    public function remove(BpmCorrection $correction): void
    {
        $this->entityManager->remove($correction);
        $this->entityManager->flush();
    }
}
