<?php

declare(strict_types=1);

namespace App\Account\UI\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The demo's nightly reset by hand (DemoReset): on the demo instance, or locally to check it (docs/debugging.md). */
#[AsCommand('flowkey:demo:reset', 'Put the demo back: the made-up library as seeded, read for Test DJ, no labels (fake source only)')]
final readonly class ResetDemoCommand
{
    public function __construct(private DemoReset $reset)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $read = ($this->reset)();
        } catch (DemoResetFailed $failed) {
            $io->error($failed->getMessage());

            return Command::FAILURE;
        }
        $io->success(\sprintf('The demo is back to the made-up library: %d playlists read for Test DJ.', $read->playlistsDone));

        return Command::SUCCESS;
    }
}
