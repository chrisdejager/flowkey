<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;

/** What one key/BPM source found for one recording; it may know the key but not the BPM, or the other way round. */
final readonly class AudioFeatures
{
    public function __construct(public ?CamelotKey $key, public ?Bpm $bpm)
    {
    }
}
