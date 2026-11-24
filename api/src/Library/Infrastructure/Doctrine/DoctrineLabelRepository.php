<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine;

use App\Library\Domain\Label\Label;
use App\Library\Domain\Label\LabelName;
use App\Library\Domain\Label\LabelRepository;
use App\Library\Domain\LabelId;
use App\Library\Domain\UserId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineLabelRepository implements LabelRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function find(UserId $user, LabelId $id): ?Label
    {
        return $this->entityManager->getRepository(Label::class)->findOneBy(['id' => $id, 'userId' => $user]);
    }

    public function nameTaken(UserId $user, LabelName $name, LabelId $except): bool
    {
        return false !== $this->entityManager->getConnection()->fetchOne(
            'SELECT 1 FROM label WHERE user_id = :user AND lower(name) = lower(:name) AND id <> :except',
            ['user' => $user->toString(), 'name' => $name->value, 'except' => $except->toString()],
        );
    }

    public function nextSortOrder(UserId $user): int
    {
        /** @var int $next */
        $next = $this->entityManager->getConnection()->fetchOne(
            'SELECT coalesce(max(sort_order) + 1, 0) FROM label WHERE user_id = :user',
            ['user' => $user->toString()],
        );

        return $next;
    }

    public function save(Label $label): void
    {
        $this->entityManager->persist($label);
        $this->entityManager->flush();
    }
}
