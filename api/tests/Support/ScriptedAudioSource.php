<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\AudioSources\AudioSource;
use App\AudioSources\LookupField;
use App\AudioSources\SourceAnswer;
use App\AudioSources\SourceSettings;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\RecordingLookup;

/** A key/BPM source for unit tests: it finds what it was given by the recordings' titles, says no to the rest, and keeps what it was asked. */
final class ScriptedAudioSource implements AudioSource
{
    /** @var list<list<string>> the titles of the recordings, per call */
    public array $asked = [];

    private readonly SourceSettings $settings;

    /**
     * @param array<string, AudioFeatures> $found by title
     * @param list<LookupField>|null       $needs default: artist and title
     */
    public function __construct(private readonly string $name, private readonly array $found = [], ?array $needs = null, int $batchSize = 10)
    {
        $this->settings = new SourceSettings($needs ?? [LookupField::artistAndTitle()], $batchSize);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function settings(): SourceSettings
    {
        return $this->settings;
    }

    public function lookup(array $recordings): SourceAnswer
    {
        $this->asked[] = array_map(static fn (RecordingLookup $recording): string => $recording->title, $recordings);
        $found = [];
        $notFound = [];
        foreach ($recordings as $recording) {
            if (isset($this->found[$recording->title])) {
                $found[$recording->recording->toString()] = $this->found[$recording->title];
            } else {
                $notFound[] = $recording->recording;
            }
        }

        return new SourceAnswer($found, $notFound);
    }
}
