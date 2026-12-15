<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\FakeData;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Run by docker/php/prod-entrypoint.sh on every start that is not on fakes (FLOWKEY_SOURCE other than fake). */
#[AsCommand('flowkey:fake-data:purge', 'Remove every user, playlist, reference and recording of the fake source')]
final readonly class PurgeFakeDataCommand
{
    public function __construct(private FakeDataPurge $purge)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $purged = $this->purge->run();
        $io->writeln(\sprintf(
            'Fake data purged: %d users, %d source references, %d recordings.',
            $purged->users,
            $purged->references,
            $purged->recordings,
        ));

        return Command::SUCCESS;
    }
}
