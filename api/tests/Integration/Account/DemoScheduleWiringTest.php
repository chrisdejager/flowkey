<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account;

use App\Account\UI\Schedule\DemoSchedule;
use App\Account\UI\Schedule\ResetDemo;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Schedule;

/**
 * Which instance resets: the schedule `demo` as the container wires it from FLOWKEY_DEMO (true on the demo only), and
 * the transport scheduler_demo the worker consumes (`messenger:consume library_reads audio_lookups scheduler_demo`).
 */
final class DemoScheduleWiringTest extends KernelTestCase
{
    private mixed $before = null;

    protected function setUp(): void
    {
        $this->before = $_ENV['FLOWKEY_DEMO'] ?? null;
    }

    protected function tearDown(): void
    {
        $_ENV['FLOWKEY_DEMO'] = $this->before;
        parent::tearDown();
    }

    #[Test]
    public function main_the_previews_and_a_local_stack_never_reset(): void
    {
        self::assertSame([], $this->schedule()->getRecurringMessages());
        self::assertInstanceOf(TransportInterface::class, self::getContainer()->get('messenger.transport.scheduler_demo'));
    }

    #[Test]
    public function the_demo_resets_every_night(): void
    {
        $_ENV['FLOWKEY_DEMO'] = 'true';

        $messages = $this->schedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        self::assertSame('every day at 04:00 Europe/Helsinki', (string) $messages[0]->getTrigger());
        $context = new MessageContext('demo', $messages[0]->getId(), $messages[0]->getTrigger(), new \DateTimeImmutable());
        self::assertEquals([new ResetDemo()], [...$messages[0]->getMessages($context)]);
    }

    private function schedule(): Schedule
    {
        self::bootKernel();
        $schedule = self::getContainer()->get(DemoSchedule::class);
        self::assertInstanceOf(DemoSchedule::class, $schedule);

        return $schedule->getSchedule();
    }
}
