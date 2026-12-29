<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\AudioSources\Analyser\AnalyserClient;
use App\AudioSources\Analyser\AnalyserDown;
use App\AudioSources\Deezer\DeezerApi;
use App\AudioSources\Deezer\DeezerTrack;
use App\AudioSources\Deezer\DeezerUnavailable;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\RecordingLookup;
use Psr\Log\LoggerInterface;

/**
 * The main key/BPM source (FLOWKEY_AUDIO_SOURCES=deezer_preview; Chris, 2026-12-29, at his own risk under Deezer's
 * terms): a recording's 30-second preview, found on Deezer by its ISRC, analysed by the analyser container (Essentia).
 * One recording at a time, as Deezer has no batch lookup. The preview's bytes live only inside analysed() and are
 * dropped when it returns: no audio is ever stored (one-way door 12). A recording Deezer has no preview for, or whose
 * preview the analyser cannot read or finds nothing in, is not found; a Deezer or analyser that is unavailable fails
 * the lookup (DeezerUnavailable, AnalyserDown), so nothing is marked not found for it (door 13). One log line per
 * recording, to see why a track has no key and BPM.
 */
final readonly class DeezerPreviewSource implements AudioSource
{
    /** Source, method and its version (one-way door 11): a change to the analysis (docker/analyser) is a new version. */
    private const string ORIGIN = 'deezer_preview/essentia-1';
    /** As many as a lookup step hands over: they are looked up one at a time anyway. */
    private const int BATCH_SIZE = 20;

    public function __construct(private DeezerApi $deezer, private AnalyserClient $analyser, private LoggerInterface $logger)
    {
    }

    public function name(): string
    {
        return self::ORIGIN;
    }

    public function settings(): SourceSettings
    {
        return new SourceSettings([LookupField::isrc()], self::BATCH_SIZE);
    }

    /**
     * @throws DeezerUnavailable
     * @throws AnalyserDown
     */
    public function lookup(array $recordings): SourceAnswer
    {
        $found = [];
        $notFound = [];
        foreach ($recordings as $recording) {
            $features = $this->featuresOf($recording);
            if (null === $features) {
                $notFound[] = $recording->recording;
            } else {
                $found[$recording->recording->toString()] = $features;
            }
        }

        return new SourceAnswer($found, $notFound);
    }

    private function featuresOf(RecordingLookup $recording): ?AudioFeatures
    {
        $started = hrtime(true);
        $track = null === $recording->isrc ? null : $this->deezer->byIsrc($recording->isrc);
        if (null === $track) {
            return $this->notFound($recording, null, 'no preview on Deezer');
        }
        $features = $this->analysed($track);
        if (null === $features) {
            return $this->notFound($recording, $track, 'the analyser cannot read the preview');
        }
        if ($features->isEmpty()) {
            return $this->notFound($recording, $track, 'the analyser found neither key nor BPM');
        }
        $this->logger->info('deezer_preview.analysed', ['recording' => $recording->recording->toString(), 'isrc' => $recording->isrc,
            'deezer_track' => $track->id, 'key' => $features->key?->toString(), 'bpm' => $features->bpm?->value,
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000)]);

        return $features;
    }

    /** The preview's bytes exist only in this call. */
    private function analysed(DeezerTrack $track): ?AudioFeatures
    {
        return $this->analyser->analyse($this->deezer->preview($track));
    }

    private function notFound(RecordingLookup $recording, ?DeezerTrack $track, string $why): null
    {
        $this->logger->info('deezer_preview.not_found', ['recording' => $recording->recording->toString(), 'isrc' => $recording->isrc,
            'deezer_track' => $track?->id, 'why' => $why]);

        return null;
    }
}
