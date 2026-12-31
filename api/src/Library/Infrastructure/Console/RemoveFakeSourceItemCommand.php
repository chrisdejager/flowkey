<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Plays the DJ who changes a playlist in Spotify: removes one item from the fake source and tells the app nothing,
 * so the click-through can see refresh-source-playlist pick it up (docs/debugging.md).
 */
#[AsCommand('flowkey:fake-source:remove-item', 'Remove the item at a position (from 1) of a fake source playlist, behind the app\'s back')]
final readonly class RemoveFakeSourceItemCommand
{
    public function __construct(private FakeSourceStore $store)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The playlist\'s id in the fake source, e.g. perjantaitanssit_21_11_2026')] string $playlist,
        #[Argument('The position as the DJ sees it, from 1')] int $position,
    ): int {
        $count = \count($this->store->load()->playlist($playlist)->items);
        if ($position < 1 || $position > $count) {
            $io->error(\sprintf('%s has no item at position %d (it has %d).', $playlist, $position, $count));

            return Command::FAILURE;
        }

        $state = $this->store->change(static fn (FakeSourceState $state): FakeSourceState => $state->withPlaylist($state->playlist($playlist)->withoutItemAt($position - 1)));
        $io->success(\sprintf('Removed item %d of %s; its snapshot is now %s.', $position, $playlist, $state->playlist($playlist)->snapshot));

        return Command::SUCCESS;
    }
}
