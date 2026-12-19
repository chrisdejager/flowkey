<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Application\ActingUser;
use App\Shared\Application\ReadBudgetUsed;
use App\Shared\Infrastructure\CallBudget;
use App\Tests\Support\InMemorySourceCalls;
use App\Tests\Support\TestUser;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** The window of 24 hours over every call to the source, and the ceiling a library read's calls stop at. */
final class CallBudgetTest extends TestCase
{
    private MockClock $clock;
    private InMemorySourceCalls $calls;
    private ActingUser $acting;
    private TestHandler $log;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-20T12:00:00.250000+00:00');
        $this->calls = new InMemorySourceCalls();
        $this->acting = new ActingUser();
        $this->acting->actAsLibraryRead(TestUser::id());
        $this->log = new TestHandler();
    }

    #[Test]
    public function every_call_is_counted_for_24_hours(): void
    {
        $budget = $this->budget(3);
        $budget->called();
        $this->clock->sleep(3600);
        $budget->called();
        $budget->called();

        self::assertSame(3, $budget->callsInWindow());

        $this->clock->sleep(86400 - 3600);
        self::assertSame(2, $budget->callsInWindow(), 'a call made exactly 24 hours ago has left the window');
    }

    #[Test]
    public function a_call_forgets_the_calls_that_left_the_window(): void
    {
        $budget = $this->budget(3);
        $budget->called();
        $this->clock->sleep(86400);
        $budget->called();

        self::assertEquals([new \DateTimeImmutable('2026-12-21T12:00:00.250000+00:00')], $this->calls->calls);
    }

    #[Test]
    public function a_read_calls_while_the_window_holds_fewer_calls_than_the_ceiling(): void
    {
        $budget = $this->budget(3);
        $budget->called();
        $budget->called();

        $budget->check('GET /v1/me/playlists');

        self::assertSame([], $this->log->getRecords());
    }

    #[Test]
    public function at_the_ceiling_a_reads_call_waits_until_the_oldest_call_leaves_the_window(): void
    {
        $budget = $this->budget(3);
        $this->calledAt('2026-12-19T13:00:00.400000+00:00', '2026-12-19T14:00:00+00:00', '2026-12-20T11:00:00+00:00');

        try {
            $budget->check('GET /v1/me/playlists');
            self::fail('A read at the ceiling should not call.');
        } catch (ReadBudgetUsed $used) {
            self::assertEquals(new \DateTimeImmutable('2026-12-20T13:00:01+00:00'), $used->retryAt, 'rounded up to a whole second');
            self::assertSame(3601, $used->retryAfterSeconds);
            self::assertSame('The library reads used their 3 calls of the last 24 hours: GET /v1/me/playlists is not sent until 2026-12-20T13:00:01+00:00.', $used->getMessage());
        }
        self::assertSame('read_budget.full', $this->log->getRecords()[0]->message);
        self::assertSame(['call' => 'GET /v1/me/playlists', 'calls_in_window' => 3, 'ceiling' => 3, 'room_at' => '2026-12-20T13:00:01+00:00'], $this->log->getRecords()[0]->context);
    }

    #[Test]
    public function above_the_ceiling_a_read_waits_until_the_window_holds_fewer_calls_than_the_ceiling(): void
    {
        $budget = $this->budget(2);
        // Her own actions went on above the ceiling: the read waits until three calls have left, not only the oldest.
        $this->calledAt('2026-12-19T13:00:00+00:00', '2026-12-19T14:00:00+00:00', '2026-12-19T15:00:00+00:00', '2026-12-20T11:00:00+00:00');

        try {
            $budget->check('GET /v1/me/tracks');
            self::fail('A read above the ceiling should not call.');
        } catch (ReadBudgetUsed $used) {
            self::assertEquals(new \DateTimeImmutable('2026-12-20T15:00:00+00:00'), $used->retryAt);
            self::assertSame(10800, $used->retryAfterSeconds, 'rounded up');
        }
    }

    #[Test]
    public function calls_that_left_the_window_leave_room_for_a_read(): void
    {
        $budget = $this->budget(2);
        $this->calledAt('2026-12-19T12:00:00.250000+00:00', '2026-12-20T11:00:00+00:00');

        $budget->check('GET /v1/me/playlists');

        self::assertSame([], $this->log->getRecords());
    }

    #[Test]
    public function her_own_calls_are_never_held_back_by_the_ceiling(): void
    {
        $budget = $this->budget(1);
        $this->calledAt('2026-12-20T11:00:00+00:00', '2026-12-20T11:30:00+00:00');
        $this->acting->actAs(TestUser::id());

        $budget->check('POST /v1/playlists/p/items');

        $this->acting->forget();
        $budget->check('GET /v1/me');
        self::assertSame([], $this->log->getRecords());
    }

    #[Test]
    public function fill_takes_the_window_to_the_ceiling_with_calls_that_leave_it_after_the_seconds_given(): void
    {
        $budget = $this->budget(3);
        $budget->called();

        self::assertSame(2, $budget->fill(120));

        self::assertSame(3, $budget->callsInWindow());
        try {
            $budget->check('GET /v1/me/playlists');
            self::fail('A read after fill should wait.');
        } catch (ReadBudgetUsed $used) {
            self::assertEquals(new \DateTimeImmutable('2026-12-20T12:02:01+00:00'), $used->retryAt, 'the filled calls leave after 120 seconds, rounded up');
        }
        self::assertSame(0, $budget->fill(120), 'a full window takes nothing more');
    }

    #[Test]
    public function the_ceiling_is_at_least_one_call(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->budget(0);
    }

    private function budget(int $ceiling): CallBudget
    {
        return new CallBudget($this->calls, $this->acting, $this->clock, new Logger('test', [$this->log]), $ceiling);
    }

    private function calledAt(string ...$moments): void
    {
        foreach ($moments as $moment) {
            $this->calls->calls[] = new \DateTimeImmutable($moment);
        }
    }
}
