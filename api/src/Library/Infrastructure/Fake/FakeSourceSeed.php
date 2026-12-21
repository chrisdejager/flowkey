<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\Sample\SampleLibrary;
use App\Shared\Infrastructure\FakeData\FakeDataPurge;

/**
 * Starts the fake source over (`flowkey:fake-source:seed`, and the demo's reset, DemoReset): every user, index and read
 * of the fake source goes first (FakeDataPurge), so nothing read from an earlier state stays and the next login is a
 * first one; then the fake source holds the made-up library (SampleLibrary), or exactly an Exportify export plus the
 * playlists of its extra-playlists.json, if any (ExtraPlaylists): the tests and make e2e.
 */
final readonly class FakeSourceSeed
{
    public function __construct(
        private ExportifyImporter $importer,
        private ExtraPlaylists $extraPlaylists,
        private FakeSourceStore $store,
        private FakeDataPurge $purge,
    ) {
    }

    public function madeUp(): FakeSourceState
    {
        return $this->startOver(SampleLibrary::madeUp());
    }

    /** @param string $directory an Exportify export: playlists.csv and one CSV per playlist */
    public function exported(string $directory): FakeSourceState
    {
        return $this->startOver($this->extraPlaylists->addTo($this->importer->import($directory), $directory));
    }

    private function startOver(FakeSourceState $state): FakeSourceState
    {
        $this->purge->run();
        $this->store->save($state);

        return $state;
    }
}
