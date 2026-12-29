<?php

declare(strict_types=1);

namespace App\AudioSources\Analyser;

/** The analyser did not answer, or not as agreed (docker/analyser/analyse.py): no analysis now, nothing learned. */
final class AnalyserDown extends \RuntimeException
{
}
