<?php

declare(strict_types=1);

namespace App\AudioSources;

use Psr\Container\ContainerInterface;

/**
 * The enabled key/BPM sources, in order, from FLOWKEY_AUDIO_SOURCES (comma-separated: `fake` on the previews and the
 * demo, empty for none), chosen at runtime like SourceAdapters, as the prod image is built before it knows where it
 * runs. The locator holds every source by its setting name (config/services.yaml). The fake key/BPM source only counts
 * on the fake music source (FLOWKEY_SOURCE): it knows nothing of the DJ's real tracks, and would mark every one of them
 * not found for good (one-way door 13) if `fake` were left in the settings of an instance on Spotify.
 */
final readonly class AudioSources
{
    public const string FAKE = 'fake';

    /** @var list<string> */
    private array $names;

    public function __construct(string $enabled, private string $musicSource, private ContainerInterface $locator)
    {
        $names = [];
        foreach (array_map(trim(...), explode(',', $enabled)) as $name) {
            if ('' === $name) {
                continue;
            }
            if (!$locator->has($name)) {
                throw new \InvalidArgumentException(\sprintf('FLOWKEY_AUDIO_SOURCES names "%s", which is no key/BPM source.', $name));
            }
            if (\in_array($name, $names, true)) {
                throw new \InvalidArgumentException(\sprintf('FLOWKEY_AUDIO_SOURCES names "%s" twice.', $name));
            }
            $names[] = $name;
        }
        $this->names = $names;
    }

    /** Null when no source is enabled here: then nothing is looked up, and nothing marked not found (one-way door 10). */
    public function chain(): ?AudioFeatureChain
    {
        $sources = [];
        foreach ($this->names as $name) {
            if (self::FAKE === $name && self::FAKE !== $this->musicSource) {
                continue;
            }
            $source = $this->locator->get($name);
            \assert($source instanceof AudioSource);
            $sources[] = $source;
        }

        return [] === $sources ? null : new AudioFeatureChain($sources);
    }
}
