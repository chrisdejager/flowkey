<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\PlaylistId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;

/** DBAL type `playlist_id`: a PostgreSQL uuid column ↔ PlaylistId, so the domain never sees plain strings. */
final class PlaylistIdType extends GuidType
{
    public const string NAME = 'playlist_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            $value instanceof PlaylistId => $value->toString(),
            null === $value, \is_string($value) => $value,
            default => throw InvalidType::new($value, self::NAME, ['null', 'string', PlaylistId::class]),
        };
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?PlaylistId
    {
        return match (true) {
            null === $value => null,
            \is_string($value) => PlaylistId::fromString($value),
            default => throw InvalidType::new($value, PlaylistId::class, ['null', 'string']),
        };
    }
}
