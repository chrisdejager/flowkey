<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

/**
 * The user the integration, API and Behat tests act as: a row in app_user without a source account (Database::empty
 * puts it back before every test). Users who log in through the fake identity provider are made by the login itself.
 */
final class TestUser
{
    public const string ID = '019ab0c0-0000-7000-8000-000000000001';
    public const string NAME = 'Fixture DJ';

    public static function id(): UserId
    {
        return UserId::fromString(self::ID);
    }

    /** The row of a user; a no-op when it exists. */
    public static function insert(Connection $connection, string $id = self::ID, string $name = self::NAME): void
    {
        $connection->executeStatement('INSERT INTO app_user (id, display_name) VALUES (:id, :name) ON CONFLICT (id) DO NOTHING', ['id' => $id, 'name' => $name]);
    }
}
