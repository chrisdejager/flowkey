<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\AudioSources\Analyser\AnalyserClient;
use App\AudioSources\Analyser\AnalyserDown;
use App\AudioSources\Deezer\DeezerApi;
use App\AudioSources\Deezer\DeezerPreviewFinder;
use App\AudioSources\Deezer\DeezerTrack;
use App\AudioSources\Deezer\DeezerUnavailable;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Application\Port\RecordingLookup;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The main key/BPM source (FLOWKEY_AUDIO_SOURCES=deezer_preview; 2026-12-29, at the maintainer's own risk under Deezer's
 * terms): a recording's 30-second preview, found on Deezer by its ISRC or else by artist and title (DeezerPreviewFinder),
 * analysed by the analyser container (Essentia). One recording at a time, as Deezer has no batch lookup. The preview's
 * bytes live only inside analysed() and are dropped when it returns: no audio is ever stored (one-way door 12). A
 * recording Deezer has no preview for (or refuses its preview), or whose preview the analyser cannot analyse or finds
 * nothing in, is not found.
 *
 * A Deezer or analyser that is unavailable (DeezerUnavailable, AnalyserDown) stops the batch there: what was answered so
 * far is the answer, the rest is asked again once Deezer's moment has come, or after ANALYSER_WAIT, so nothing is marked
 * not found for it (door 13). One log line per recording, to see why a track has no key and BPM, with the analysis's id that the
 * analyser's own line carries; a stop has its own (`deezer_preview.stopped`), with the recording it stopped at and why.
 */
final readonly class DeezerPreviewSource implements AudioSource
{
    /** Source, method and its version (one-way door 11): a change to the analysis (docker/analyser) is a new version. */
    private const string ORIGIN = 'deezer_preview/essentia-1';
    /** As many as a lookup step hands over: they are looked up one at a time anyway. */
    private const int BATCH_SIZE = 20;
    /** Long enough for its container to be restarted, or for someone to look at it. */
    private const string ANALYSER_WAIT = '+15 minutes';

    public function __construct(private DeezerPreviewFinder $finder, private DeezerApi $deezer, private AnalyserClient $analyser,
        private ClockInterface $clock, private LoggerInterface $logger)
    {
    }

    public function name(): string
    {
        return self::ORIGIN;
    }

    public function settings(): SourceSettings
    {
        return new SourceSettings([LookupField::isrc(), LookupField::artistAndTitle()], self::BATCH_SIZE);
    }

    public function lookup(array $recordings): SourceAnswer
    {
        $found = [];
        $notFound = [];
        foreach ($recordings as $recording) {
            try {
                $features = $this->featuresOf($recording);
            } catch (DeezerUnavailable $unavailable) {
                return new SourceAnswer($found, $notFound, $this->stopped($recording, $unavailable, $unavailable->busy, $unavailable->retryAt));
            } catch (AnalyserDown $down) {
                return new SourceAnswer($found, $notFound, $this->stopped($recording, $down, false, $this->clock->now()->modify(self::ANALYSER_WAIT)));
            }
            if (null === $features) {
                $notFound[] = $recording->recording;
            } else {
                $found[$recording->recording->toString()] = $features;
            }
        }

        return new SourceAnswer($found, $notFound);
    }

    private function stopped(RecordingLookup $at, \RuntimeException $why, bool $busy, \DateTimeImmutable $retryAt): AudioSourceUnavailable
    {
        $this->logger->warning('deezer_preview.stopped', ['recording' => $at->recording->toString(), 'isrc' => $at->isrc, 'why' => $why->getMessage(),
            'retry_at' => $retryAt->format(\DATE_ATOM)]);

        return new AudioSourceUnavailable(self::ORIGIN, $busy, $retryAt);
    }

    /**
     * @throws DeezerUnavailable
     * @throws AnalyserDown
     */
    private function featuresOf(RecordingLookup $recording): ?AudioFeatures
    {
        $track = $this->finder->find($recording);
        if (null === $track) {
            return $this->notFound($recording, null, null, 'no preview on Deezer');
        }
        $analysis = Uuid::v7()->toRfc4122();
        $features = $this->analysed($track, $analysis);
        if (false === $features) {
            return $this->notFound($recording, $track, null, 'Deezer refused the preview');
        }
        if (null === $features) {
            return $this->notFound($recording, $track, $analysis, 'the analyser cannot analyse the preview');
        }
        if ($features->isEmpty()) {
            return $this->notFound($recording, $track, $analysis, 'the analyser found neither key nor BPM');
        }
        $this->logger->info('deezer_preview.analysed', ['recording' => $recording->recording->toString(), 'isrc' => $recording->isrc,
            'deezer_track' => $track->id, 'analysis' => $analysis, 'key' => $features->key?->toString(), 'bpm' => $features->bpm?->value]);

        return $features;
    }

    /**
     * The preview's bytes exist only in this call.
     *
     * @return AudioFeatures|false|null false: Deezer refused this preview; null: the analyser could not analyse it
     */
    private function analysed(DeezerTrack $track, string $analysis): AudioFeatures|false|null
    {
        $audio = $this->deezer->preview($track);

        return null === $audio ? false : $this->analyser->analyse($audio, $analysis);
    }

    /** @param ?string $analysis the id the analyser logged its line with, when it was asked */
    private function notFound(RecordingLookup $recording, ?DeezerTrack $track, ?string $analysis, string $why): null
    {
        $this->logger->info('deezer_preview.not_found', ['recording' => $recording->recording->toString(), 'isrc' => $recording->isrc,
            'deezer_track' => $track?->id, 'analysis' => $analysis, 'why' => $why]);

        return null;
    }
}
