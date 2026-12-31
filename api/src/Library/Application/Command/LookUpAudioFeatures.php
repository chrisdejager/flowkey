<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * One step of the key/BPM lookup, on the worker's queue audio_lookups (config/packages/messenger.yaml). No payload:
 * there is one lookup for the instance (AudioLookup), and each step takes the next recordings that have no key/BPM
 * status. Sent by AudioLookupQueue when a read finds the lookup idle, and by each step for the next, delayed while the
 * lookup waits for a busy or failing key/BPM source.
 */
final readonly class LookUpAudioFeatures
{
}
