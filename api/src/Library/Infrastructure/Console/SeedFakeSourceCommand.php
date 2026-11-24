<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Infrastructure\Fake\ExportifyImporter;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** `make fixtures`, step 1: the fake source's state becomes exactly the export in the directory. */
#[AsCommand('flowkey:fake-source:seed', 'Reset the fake source to an Exportify export (playlists.csv + one CSV per playlist)')]
final readonly class SeedFakeSourceCommand
{
    public function __construct(private ExportifyImporter $importer, private FakeSourceStore $store)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The directory of the export, e.g. ../fixtures/exportify-sample')] string $directory): int
    {
        $state = $this->importer->import($directory);
        $this->store->save($state);
        $io->success(\sprintf('The fake source holds the %d playlists of %s.', \count($state->playlists), $directory));

        return Command::SUCCESS;
    }
}
