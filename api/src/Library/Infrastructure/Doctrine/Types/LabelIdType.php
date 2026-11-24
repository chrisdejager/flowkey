<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\LabelId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;

/** DBAL type `label_id`: a PostgreSQL uuid column ↔ LabelId, so the domain never sees plain strings. */
final class LabelIdType extends GuidType
{
    public const string NAME = 'label_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            $value instanceof LabelId => $value->toString(),
            null === $value, \is_string($value) => $value,
            default => throw InvalidType::new($value, self::NAME, ['null', 'string', LabelId::class]),
        };
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?LabelId
    {
        return match (true) {
            null === $value => null,
            \is_string($value) => LabelId::fromString($value),
            default => throw InvalidType::new($value, LabelId::class, ['null', 'string']),
        };
    }
}
