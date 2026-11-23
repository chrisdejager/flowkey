<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\UserId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;

/** DBAL type `user_id`: a PostgreSQL uuid column ↔ UserId, so the domain never sees plain strings. */
final class UserIdType extends GuidType
{
    public const string NAME = 'user_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            $value instanceof UserId => $value->toString(),
            null === $value, \is_string($value) => $value,
            default => throw InvalidType::new($value, self::NAME, ['null', 'string', UserId::class]),
        };
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?UserId
    {
        return match (true) {
            null === $value => null,
            \is_string($value) => UserId::fromString($value),
            default => throw InvalidType::new($value, UserId::class, ['null', 'string']),
        };
    }
}
