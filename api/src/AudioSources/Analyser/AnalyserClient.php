<?php

declare(strict_types=1);

namespace App\AudioSources\Analyser;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\InvalidValue;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The analyser container (docker/analyser/analyse.py, ANALYSER_URL): the audio's bytes go there in memory and come
 * back as a key and a BPM, either of which it may not know; it keeps nothing (one-way door 12). Every analysis carries
 * the caller's id for it in X-Request-Id, which the analyser logs with its line (a lookup runs in the worker, outside
 * any request, so there is no request id to pass on). Audio it cannot analyse (422) is no analysis; anything else it
 * answers is AnalyserDown.
 */
final readonly class AnalyserClient
{
    /** An analysis takes well under a second; far more means the analyser is stuck. */
    private const int TIMEOUT_SECONDS = 30;

    public function __construct(private HttpClientInterface $http, private string $analyserUrl)
    {
    }

    /**
     * @param string $requestId this analysis's id, which the caller logs too
     *
     * @throws AnalyserDown
     */
    public function analyse(string $audio, string $requestId): ?AudioFeatures
    {
        try {
            $response = $this->http->request('POST', $this->analyserUrl.'/analyse', [
                'body' => $audio,
                'headers' => ['X-Request-Id' => $requestId],
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
            if (422 === $response->getStatusCode()) {
                return null;
            }

            // Any other status but 2xx throws here, as no answer at all does.
            return self::features($response->getContent(), $requestId);
        } catch (ExceptionInterface $failed) {
            throw new AnalyserDown(\sprintf('The analyser did not answer analysis %s: %s', $requestId, $failed->getMessage()), previous: $failed);
        }
    }

    private static function features(string $body, string $requestId): AudioFeatures
    {
        try {
            $answer = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
            if (!\is_array($answer) || !\array_key_exists('key', $answer) || !\array_key_exists('bpm', $answer)) {
                throw new \UnexpectedValueException('no key and bpm');
            }

            return new AudioFeatures(self::key($answer['key']), self::bpm($answer['bpm']));
        } catch (\JsonException|\UnexpectedValueException|InvalidValue $unexpected) {
            throw new AnalyserDown(\sprintf('The analyser answered analysis %s with %s: %s', $requestId, $body, $unexpected->getMessage()), previous: $unexpected);
        }
    }

    private static function key(mixed $key): ?CamelotKey
    {
        if (null === $key) {
            return null;
        }

        return \is_string($key) ? CamelotKey::fromString($key) : throw new \UnexpectedValueException('a key that is no string');
    }

    private static function bpm(mixed $bpm): ?Bpm
    {
        if (null === $bpm) {
            return null;
        }

        return \is_int($bpm) || \is_float($bpm) ? new Bpm((float) $bpm) : throw new \UnexpectedValueException('a bpm that is no number');
    }
}
