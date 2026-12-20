<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Infrastructure\Fake\ExportifyImporter;
use App\Library\Infrastructure\Fake\ExtraPlaylists;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\Sample\SampleLibrary;
use App\Shared\Infrastructure\FakeData\FakeDataPurge;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `make fixtures`, `make setup` and a preview's first start (docker/php/prod-entrypoint.sh): starts the fake source
 * over. Every user, index and read of the fake source goes first (FakeDataPurge), so nothing read from an earlier state
 * stays and the next login is a first one. Without a directory the fake source becomes the made-up library
 * (SampleLibrary), which those three then read for Test DJ (flowkey:fake-source:read-for-test-dj); with a directory it
 * becomes exactly that Exportify export, plus the playlists of its extra-playlists.json, if any (ExtraPlaylists): the
 * tests and make e2e (fixtures/exportify-sample, read at the first login).
 */
#[AsCommand('flowkey:fake-source:seed', 'Start the fake source over: the made-up library, or an Exportify export (playlists.csv + one CSV per playlist)')]
final readonly class SeedFakeSourceCommand
{
    public function __construct(
        private ExportifyImporter $importer,
        private ExtraPlaylists $extraPlaylists,
        private FakeSourceStore $store,
        private FakeDataPurge $purge,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The directory of an Exportify export, e.g. ../fixtures/exportify-sample; none: the made-up library')] ?string $directory = null,
    ): int {
        $this->purge->run();
        $state = null === $directory ? SampleLibrary::madeUp() : $this->exported($directory);
        $this->store->save($state);
        $io->success(\sprintf('The fake source holds the %d playlists of %s.', \count($state->playlists), $directory ?? 'the made-up library'));

        return Command::SUCCESS;
    }

    private function exported(string $directory): FakeSourceState
    {
        return $this->extraPlaylists->addTo($this->importer->import($directory), $directory);
    }
}
