<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account;

use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Account\Domain\Tokens;
use App\Account\UI\Schedule\NightlySchedule;
use App\Account\UI\Schedule\ReadNightly;
use App\Library\Application\Command\QueueLibraryRead;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Transport\TransportInterface;

/** The nightly read through the real container: its schedule is off by default, and its message queues the reads. */
final class ReadNightlyTest extends DatabaseTestCase
{
    #[Test]
    public function the_worker_has_the_schedule_which_is_empty_by_default(): void
    {
        $schedule = self::getContainer()->get(NightlySchedule::class);
        self::assertInstanceOf(NightlySchedule::class, $schedule);

        self::assertSame([], $schedule->getSchedule()->getRecurringMessages());
        self::assertInstanceOf(TransportInterface::class, self::getContainer()->get('messenger.transport.scheduler_nightly'));
    }

    #[Test]
    public function queues_a_read_for_everyone_at_the_source_except_one_whose_read_is_on_its_way(): void
    {
        $busy = $this->account('fake', 'busy');
        $idle = $this->account('fake', 'idle');
        $this->account('spotify', 'elsewhere');
        $bus = self::getContainer()->get(CommandBus::class);
        self::assertInstanceOf(CommandBus::class, $bus);
        $bus->dispatch(new QueueLibraryRead($busy->toString(), 'refresh'));

        $bus->dispatch(new ReadNightly());

        $reads = $this->connection()->fetchAllKeyValue('SELECT user_id, trigger FROM sync_run');
        self::assertEqualsCanonicalizing([$busy->toString() => 'refresh', $idle->toString() => 'nightly'], $reads);
        self::assertCount(2, $reads);
    }

    private function account(string $source, string $externalId): UserId
    {
        $accounts = self::getContainer()->get(SourceAccountRepository::class);
        self::assertInstanceOf(SourceAccountRepository::class, $accounts);
        $user = $accounts->nextUserId();
        $accounts->save(SourceAccount::opened($user, $source, $externalId, $externalId, new Tokens(new AccessToken('access'), new RefreshToken('refresh'),
            new \DateTimeImmutable('2027-01-02T00:00:00+00:00'))));

        return $user;
    }
}
