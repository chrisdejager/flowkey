<?php

declare(strict_types=1);

namespace App\Tests\Integration\AudioSources;

use App\AudioSources\Analyser\AnalyserClient;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $features = self::analyser()->analyse(self::DEEZER_ID3_TAG.self::mp3(), 'analyser-test');

        self::assertSame('8A', $features?->key?->toString());
        self::assertEqualsWithDelta(120.0, $features->bpm?->value, 2.0);
    }

    #[Test]
    public function an_id3v2_4_tag_with_a_footer_is_skipped_too(): void
    {
        // Flag bit 4 announces a 10-byte footer ("3DI") after the tag's 4 bytes of frames.
        $tag = "ID3\x04\x00\x10\x00\x00\x00\x04"."\x00\x00\x00\x00"."3DI\x04\x00\x10\x00\x00\x00\x04";

        $features = self::analyser()->analyse($tag.self::mp3(), 'analyser-test');

        self::assertSame('8A', $features?->key?->toString());
    }

    #[Test]
    public function audio_at_48_khz_is_resampled_first(): void
    {
        $features = self::analyser()->analyse(self::wav(48000, self::aMinorAt120Bpm(48000)), 'analyser-test');

        self::assertSame('8A', $features?->key?->toString());
        self::assertEqualsWithDelta(120.0, $features->bpm?->value, 2.0);
    }

    #[Test]
    public function silence_has_neither_key_nor_bpm(): void
    {
        $features = self::analyser()->analyse(self::wav(44100, array_fill(0, 44100, 0.0)), 'analyser-test');

        self::assertNotNull($features);
        self::assertTrue($features->isEmpty(), 'not the 738 BPM the rhythm extractor makes of it');
    }

    /** @return iterable<string, array{string}> */
    public static function unanalysable(): iterable
    {
        yield 'bytes that are no audio' => ['no audio at all'];
        yield 'samples that are no numbers (Essentia loops for ever on NaN)' => [self::wav(44100, array_fill(0, 44100, \NAN))];
        yield 'an analysis that fails (Essentia cannot resample 100 Hz)' => [self::wav(100, array_fill(0, 1000, 0.0))];
        yield 'more than 5 MB' => [str_repeat("\0", 5 * 1024 * 1024 + 1)];
    }

    #[Test]
    #[DataProvider('unanalysable')]
    public function audio_it_cannot_analyse_is_no_analysis(string $audio): void
    {
        self::assertNull(self::analyser()->analyse($audio, 'analyser-test'));
    }

    private static function mp3(): string
    {
        $mp3 = file_get_contents(\dirname(__DIR__, 2).'/Fixtures/audio/a-minor-120-bpm.mp3');
        self::assertIsString($mp3);

        return $mp3;
    }

    /**
     * 10 seconds of an A minor chord struck on every beat at 120 BPM with a low thump under it, as the MP3 fixture's
     * generator makes it (a-minor-120-bpm.py), without the overtones.
     *
     * @return list<float>
     */
    private static function aMinorAt120Bpm(int $rate): array
    {
        $samples = [];
        for ($n = 0; $n < 10 * $rate; ++$n) {
            $t = $n / $rate;
            $phase = fmod($t, 0.5);
            $chord = 0.0;
            foreach ([110.0, 220.0, 261.63, 329.63] as $frequency) {
                $chord += sin(2 * \M_PI * $frequency * $t);
            }
            $samples[] = ($chord * exp(-$phase * 8) / 6 + sin(2 * \M_PI * 55 * $t) * exp(-$phase * 50) * 1.2) * 0.5;
        }

        return $samples;
    }

    /**
     * A mono WAV of 32-bit float samples, made here and kept nowhere.
     *
     * @param list<float> $samples
     */
    private static function wav(int $rate, array $samples): string
    {
        $data = pack('g*', ...$samples);

        return 'RIFF'.pack('V', 36 + \strlen($data)).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 3, 1, $rate, $rate * 4, 4, 32)
            .'data'.pack('V', \strlen($data)).$data;
    }

    private static function analyser(): AnalyserClient
    {
        $url = $_SERVER['ANALYSER_URL'] ?? null;
        self::assertIsString($url, 'ANALYSER_URL, api/.env');

        return new AnalyserClient(HttpClient::create(), $url);
    }
}
