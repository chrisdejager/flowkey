<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\RecordingId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;

/** DBAL type `recording_id`: a PostgreSQL uuid column ↔ RecordingId, so the domain never sees plain strings. */
final class RecordingIdType extends GuidType
{
    public const string NAME = 'recording_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            $value instanceof RecordingId => $value->toString(),
            null === $value, \is_string($value) => $value,
            default => throw InvalidType::new($value, self::NAME, ['null', 'string', RecordingId::class]),
        };
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?RecordingId
    {
        return match (true) {
            null === $value => null,
            \is_string($value) => RecordingId::fromString($value),
            default => throw InvalidType::new($value, RecordingId::class, ['null', 'string']),
        };
    }
}
