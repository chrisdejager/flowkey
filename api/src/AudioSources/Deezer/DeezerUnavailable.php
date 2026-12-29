<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

/** Deezer refused (429, HTTP 200 with an error object, 5xx, an answer it should not give) or did not answer. */
final class DeezerUnavailable extends \RuntimeException
{
}
