<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Console;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureStore;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One recording of the library, named by its ISRC or, when it has none, by artist and title, through the key/BPM
 * sources this instance asks (FLOWKEY_AUDIO_SOURCES), as one lookup step would, in the foreground: each source logs its
 * steps (deezer_preview: deezer_preview.analysed, .not_found or .stopped, on stderr), the answer is shown, and nothing
 * is stored, so it can be run again. `make analyse ISRC=…` (or TRACK=…) runs it with deezer_preview (docs/debugging.md).
 */
#[AsCommand('flowkey:audio:analyse', 'Look up one recording\'s key and BPM by its ISRC, or by artist and title, without storing the answer')]
final readonly class AnalyseCommand
{
    public function __construct(private AudioFeatureStore $store, private ?AudioFeatureProvider $provider)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Its ISRC, e.g. GBDUW0000059, or "<artist> - <title>"')] string $track): int
    {
        if (null === $this->provider) {
            $io->error('No key/BPM source is enabled here (FLOWKEY_AUDIO_SOURCES).');

            return Command::FAILURE;
        }
        $recording = $this->recording($track, $io);
        if (null === $recording) {
            return Command::FAILURE;
        }
        $id = $recording->recording->toString();
        $io->writeln(\sprintf('%s by %s (%s, recording %s)', $recording->title, implode(', ', $recording->artists),
            null === $recording->isrc ? 'no ISRC' : 'ISRC '.$recording->isrc, $id));

        $answer = $this->provider->lookup([$recording]);
        if (null !== $answer->stopped) {
            $io->error(\sprintf('%s cannot answer now; try again after %s. Its log line says why.', $answer->stopped->source, $answer->stopped->retryAt->format(\DATE_ATOM)));

            return Command::FAILURE;
        }
        $found = $answer->found[$id] ?? null;
        $io->success(null === $found
            ? \sprintf('Not found (%s). Nothing stored.', $answer->notFound[$id] ?? '?')
            : \sprintf('Key %s, BPM %s. Nothing stored.',
                null === $found->key ? 'unknown' : \sprintf('%s (%s)', $found->key->toString(), $found->keyOrigin),
                null === $found->bpm ? 'unknown' : \sprintf('%s (%s)', $found->bpm->value, $found->bpmOrigin)));

        return Command::SUCCESS;
    }

    private function recording(string $track, SymfonyStyle $io): ?RecordingLookup
    {
        [$artist, $title] = array_map(trim(...), [...explode(' - ', $track, 2), '']);
        if ('' === $title) {
            $recording = $this->store->recordingWithIsrc($artist);
            $missing = \sprintf('has ISRC %s', $artist);
        } else {
            $recording = $this->store->recordingByArtistAndTitle($artist, $title);
            $missing = \sprintf('is "%s" by %s', $title, $artist);
        }
        if (null === $recording) {
            $io->error(\sprintf('No recording in the library %s.', $missing));
        }

        return $recording;
    }
}
