<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Shared\Infrastructure\CallBudget;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Plays a day of calls: the window of the last 24 hours is filled up to the reads' ceiling with calls that leave it
 * after $seconds (CallBudget::fill), so a library read waits for the budget until then, on the fake source as on
 * Spotify (docs/debugging.md, *The daily budget*). The DJ's own actions go on meanwhile. Only on the fake source: on
 * Spotify it would fill the real window and hold the DJ's reads back for nothing.
 */
#[AsCommand('flowkey:read-budget:fill', 'Use up the library reads\' daily budget for some seconds, so a read waits for it')]
final readonly class ReadBudgetFillCommand
{
    /** @param string $source FLOWKEY_SOURCE: fake or spotify */
    public function __construct(private CallBudget $budget, private ClockInterface $clock, private string $source)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('How long, in seconds from now; over 60 a library read waits in the queue instead of in the worker')] int $seconds,
    ): int {
        if ('fake' !== $this->source) {
            $io->error(\sprintf('Only on the fake source (FLOWKEY_SOURCE=fake), not on %s: it would fill the real window of calls.', $this->source));

            return Command::FAILURE;
        }
        if ($seconds < 1 || $seconds > CallBudget::WINDOW_SECONDS) {
            $io->error(\sprintf('Seconds from 1 to %d, not %d.', CallBudget::WINDOW_SECONDS, $seconds));

            return Command::FAILURE;
        }
        $added = $this->budget->fill($seconds);
        $io->success(\sprintf('Added %d calls: library reads wait until %s at the latest.', $added,
            $this->clock->now()->modify(\sprintf('+%d seconds', $seconds))->format(\DATE_ATOM)));

        return Command::SUCCESS;
    }
}
