<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Infrastructure\DbalSourceCalls;
use App\Shared\Infrastructure\SourceCalls;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\Database;
use PHPUnit\Framework\Attributes\Test;

/** The calls to the source in the database (table source_call), so php and the worker count them together. */
final class DbalSourceCallsTest extends DatabaseTestCase
{
    #[Test]
    public function it_counts_the_calls_after_a_moment_and_names_the_n_th_newest(): void
    {
        $calls = $this->calls();
        $calls->record(self::at('10:00:00.500000'), self::at('00:00'));
        $calls->record(self::at('11:00'), self::at('00:00'), 2);
        $calls->record(self::at('12:00'), self::at('00:00'));

        self::assertSame(4, $calls->countSince(self::at('09:00')));
        self::assertSame(3, $calls->countSince(self::at('10:00:00.500000')), 'a call at the moment itself is not after it');
        self::assertEquals(self::at('12:00'), $calls->newestSince(self::at('09:00'), 1));
        self::assertEquals(self::at('11:00'), $calls->newestSince(self::at('09:00'), 3));
        self::assertEquals(self::at('10:00:00.500000'), $calls->newestSince(self::at('09:00'), 4), 'to the microsecond');
        self::assertNull($calls->newestSince(self::at('09:00'), 5));
        self::assertNull($calls->newestSince(self::at('10:30'), 4));
    }

    #[Test]
    public function a_record_forgets_the_calls_at_or_before_the_moment_given(): void
    {
        $calls = $this->calls();
        $calls->record(self::at('10:00'), self::at('00:00'));
        $calls->record(self::at('11:00'), self::at('00:00'));
        $calls->record(self::at('12:00'), self::at('10:00'));

        self::assertSame(['2026-12-20 11:00:00+00', '2026-12-20 12:00:00+00'],
            $this->connection()->fetchFirstColumn("SELECT to_char(called_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS\"+00\"') FROM source_call ORDER BY called_at"));
    }

    #[Test]
    public function forget_all_forgets_every_call(): void
    {
        $calls = $this->calls();
        $calls->record(self::at('10:00'), self::at('00:00'), 3);

        $calls->forgetAll();

        self::assertSame(0, $calls->countSince(self::at('00:00')));
    }

    #[Test]
    public function a_record_that_fails_inside_the_djs_command_s_transaction_leaves_that_transaction_usable(): void
    {
        // CallBudget::called logs a failed count and goes on; the command's own transaction must still commit.
        $calls = $this->calls();
        $this->connection()->beginTransaction();
        try {
            $calls->record(new \DateTimeImmutable()->setDate(300000, 1, 1), self::at('00:00'));
            self::fail('A moment PostgreSQL cannot hold should fail.');
        } catch (\Doctrine\DBAL\Exception) {
        }

        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->connection()->commit();

        self::assertSame(2, $this->connection()->fetchOne('SELECT count(*) FROM app_user'));
    }

    #[Test]
    public function the_tests_database_reset_empties_it(): void
    {
        $this->calls()->record(self::at('10:00'), self::at('00:00'));

        Database::empty($this->connection());

        self::assertSame(0, $this->calls()->countSince(self::at('00:00')));
    }

    private function calls(): SourceCalls
    {
        $calls = self::getContainer()->get(SourceCalls::class);
        self::assertInstanceOf(DbalSourceCalls::class, $calls);

        return $calls;
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-20T'.$time.'+00:00');
    }
}
