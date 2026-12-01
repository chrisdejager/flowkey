<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Domain\UserId;
use App\Library\Infrastructure\Dbal\DbalFoundOnStore;
use App\Library\Infrastructure\SeededCurrentUser;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Uid\Uuid;

final class DbalFoundOnStoreTest extends DatabaseTestCase
{
    #[Test]
    public function found_on_of_more_recordings_than_one_statement_holds_is_stored_and_only_moves_earlier(): void
    {
        $user = UserId::fromString(SeededCurrentUser::ID);
        $earliest = [];
        for ($n = 0; $n < 2300; ++$n) {
            $id = Uuid::v7()->toRfc4122();
            $this->connection()->insert('recording', ['id' => $id, 'title' => 't'.$n, 'artists' => '{a}', 'duration_ms' => 1]);
            $earliest[$id] = new \DateTimeImmutable('2025-06-01T10:00:00+00:00');
        }
        $store = new DbalFoundOnStore($this->connection());
        $store->recordEarliest($user, $earliest);

        // Half of them get an earlier date, the other half a later one.
        $changed = [];
        foreach (array_keys($earliest) as $n => $id) {
            $changed[$id] = new \DateTimeImmutable($n % 2 ? '2025-01-01T10:00:00+00:00' : '2025-12-01T10:00:00+00:00');
        }
        $store->recordEarliest($user, $changed);

        self::assertSame([['2025-01-01 10:00:00+00', 1150], ['2025-06-01 10:00:00+00', 1150]], $this->connection()->fetchAllNumeric(
            'SELECT found_on, count(*) FROM found_on GROUP BY found_on ORDER BY found_on',
        ));
        $store->recordEarliest($user, []);
        self::assertSame(2300, $this->connection()->fetchOne('SELECT count(*) FROM found_on'));
    }
}
