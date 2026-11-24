<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\SnapshotId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\TextType;

/** DBAL type `snapshot_id`: a text column ↔ SnapshotId. */
final class SnapshotIdType extends TextType
{
    public const string NAME = 'snapshot_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            $value instanceof SnapshotId => $value->value,
            null === $value, \is_string($value) => $value,
            default => throw InvalidType::new($value, self::NAME, ['null', 'string', SnapshotId::class]),
        };
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?SnapshotId
    {
        return match (true) {
            null === $value => null,
            \is_string($value) => new SnapshotId($value),
            default => throw InvalidType::new($value, SnapshotId::class, ['null', 'string']),
        };
    }
}
