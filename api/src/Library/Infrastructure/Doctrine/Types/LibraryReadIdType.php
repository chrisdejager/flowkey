<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\LibraryRead\LibraryReadId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;

/** DBAL type `library_read_id`: a PostgreSQL uuid column ↔ LibraryReadId, so the domain never sees plain strings. */
final class LibraryReadIdType extends GuidType
{
    public const string NAME = 'library_read_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            $value instanceof LibraryReadId => $value->toString(),
            null === $value, \is_string($value) => $value,
            default => throw InvalidType::new($value, self::NAME, ['null', 'string', LibraryReadId::class]),
        };
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?LibraryReadId
    {
        return match (true) {
            null === $value => null,
            \is_string($value) => LibraryReadId::fromString($value),
            default => throw InvalidType::new($value, LibraryReadId::class, ['null', 'string']),
        };
    }
}
