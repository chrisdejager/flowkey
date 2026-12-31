<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Plays Spotify blocking Flowkey: the fake source answers every call as busy for the next $seconds, in every process
 * (its busy mode, FakeMusicSource), so a preview shows a read that waits and the DJ's actions refused meanwhile; 0 ends
 * it (docs/debugging.md, *A read that waits*).
 */
#[AsCommand('flowkey:fake-source:busy', 'Make the fake source busy for some seconds, as Spotify blocking Flowkey (0 ends it)')]
final readonly class FakeSourceBusyCommand
{
    public function __construct(private FakeSourceStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('How long, in seconds from now; over 60 a library read waits in the queue instead of in the worker')] int $seconds,
    ): int {
        if ($seconds < 0) {
            $io->error(\sprintf('Seconds from 0 on, not %d.', $seconds));

            return Command::FAILURE;
        }
        $until = 0 === $seconds ? null
            : new \DateTimeImmutable('@'.((int) ceil((float) $this->clock->now()->format('U.u')) + $seconds));
        $this->store->change(static fn (FakeSourceState $state): FakeSourceState => $state->withBusyUntil($until));
        $io->success(null === $until ? 'The fake source is no longer busy.' : \sprintf('The fake source is busy until %s.', $until->format(\DATE_ATOM)));

        return Command::SUCCESS;
    }
}
