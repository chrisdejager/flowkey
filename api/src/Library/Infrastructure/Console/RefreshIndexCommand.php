<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Application\Command\RefreshIndex;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\PlaylistsQuery;
use App\Shared\Application\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** `make fixtures`, step 2: the refresh-index command through the bus, as the header's Refresh button will send it. */
#[AsCommand('flowkey:index:refresh', 'Sync the index with the music source (refresh-index) for the current user')]
final readonly class RefreshIndexCommand
{
    public function __construct(private CommandBus $bus, private CurrentUser $user, private PlaylistsQuery $playlists)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $this->bus->dispatch(new RefreshIndex());
        $io->success(\sprintf('The index holds %d playlists.', \count($this->playlists->forUser($this->user->id()))));

        return Command::SUCCESS;
    }
}
