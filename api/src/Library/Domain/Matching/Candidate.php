<?php

declare(strict_types=1);

namespace App\Library\Domain\Matching;

use App\Library\Domain\Bpm;
use App\Library\Domain\BpmFactor;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\RecordingId;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\TrackReference;

/**
 * A track of the pool (the DJ's Liked songs plus every track in their playlists) that passed the key, BPM, source and
 * not-double filters (the SQL pre-filter): what the Matcher sorts. The reference is the one picked from the pool (the
 * one the DJ liked last, else the one added to a playlist last), so the UI can insert and play exactly that one. The labels are the
 * ones the DJ gave the recording by putting it in a label playlist.
 */
final readonly class Candidate
{
    /**
     * @param list<string>   $artists
     * @param Bpm            $bpm           corrected by the DJ's factor (spec, US10)
     * @param list<LabelTag> $labels        in the DJ's label order; none when the recording is in no label playlist
     * @param BpmFactor|null $bpmCorrection the DJ's correction of the provider's BPM; null when the DJ made none
     */
    public function __construct(
        public RecordingId $recording,
        public TrackReference $reference,
        public string $title,
        public array $artists,
        public CamelotKey $key,
        public Bpm $bpm,
        public ?\DateTimeImmutable $foundOn,
        public ?ReleaseDate $released,
        public int $durationMs,
        public array $labels = [],
        public ?BpmFactor $bpmCorrection = null,
    ) {
    }
}
