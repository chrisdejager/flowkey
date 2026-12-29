<?php

declare(strict_types=1);

namespace App\Tests\Integration\AudioSources;

use App\AudioSources\Analyser\AnalyserClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;

/**
 * The one test against the real analyser container (compose.yaml, always on in dev and CI), with Symfony's real HTTP
 * client: the test container's refuses every request (NoSpotifyInTests).
 */
final class AnalyserTest extends TestCase
{
    /** The empty ID3v2.4 tag a Deezer preview starts with (libsndfile does not skip it when reading from memory). */
    private const string DEEZER_ID3_TAG = "ID3\x04\x00\x00\x00\x00\x00\x00";

    #[Test]
    public function an_mp3_of_an_a_minor_chord_at_120_bpm_is_8a_at_120_bpm(): void
    {
        $mp3 = file_get_contents(\dirname(__DIR__, 2).'/Fixtures/audio/a-minor-120-bpm.mp3');
        self::assertIsString($mp3);

        $features = self::analyser()->analyse(self::DEEZER_ID3_TAG.$mp3);

        self::assertSame('8A', $features?->key?->toString());
        self::assertEqualsWithDelta(120.0, $features->bpm?->value, 2.0);
    }

    #[Test]
    public function bytes_that_are_no_audio_are_no_analysis(): void
    {
        self::assertNull(self::analyser()->analyse('no audio at all'));
    }

    private static function analyser(): AnalyserClient
    {
        $url = $_SERVER['ANALYSER_URL'] ?? null;
        self::assertIsString($url, 'ANALYSER_URL, api/.env');

        return new AnalyserClient(HttpClient::create(), $url);
    }
}
