<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Application\Sync\PlaylistIndexSync;
use App\Shared\Application\ActingUser;
use App\Shared\Domain\InvalidValue;
use App\Shared\Domain\UserId;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * A whole read of one user's library in the foreground, with its log on the console: to reproduce what the worker
 * does (docs/debugging.md). It records no run; the sidebar follows only the worker's reads. Its calls are a library
 * read's: they stop at the reads' daily ceiling (CallBudget) as the worker's do.
 */
#[AsCommand('flowkey:library:read', 'Read a user\'s whole library from the source into the index, in the foreground')]
final readonly class ReadLibraryCommand
{
    public function __construct(private PlaylistIndexSync $sync, private ActingUser $acting)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Our user id (app_user.id)')] string $user): int
    {
        try {
            $id = UserId::fromString($user);
        } catch (InvalidValue $invalid) {
            $io->error($invalid->getMessage());

            return Command::INVALID;
        }

        $this->acting->actAsLibraryRead($id);
        try {
            $report = $this->sync->syncAll($id);
        } finally {
            $this->acting->forget();
        }
        $io->success(\sprintf('Read %d playlists (%d new, %d changed) and %d Liked songs.',
            $report->added + $report->changed + $report->unchanged, $report->added, $report->changed, $report->likedSongs));

        return Command::SUCCESS;
    }
}
