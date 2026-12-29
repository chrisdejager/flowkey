<?php

declare(strict_types=1);

namespace App\AudioSources\Analyser;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\InvalidValue;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The analyser container (docker/analyser/analyse.py, ANALYSER_URL): the audio's bytes go there in memory and come
 * back as a key and a BPM, either of which it may not know; it keeps nothing (one-way door 12). Every analysis carries
 * an id of its own in X-Request-Id, which the analyser logs with its line: a lookup runs in the worker, outside any
 * request. Audio it cannot read (422) is no analysis; anything else it answers is AnalyserDown.
 */
final readonly class AnalyserClient
{
    /** An analysis takes well under a second; far more means the analyser is stuck. */
    private const int TIMEOUT_SECONDS = 30;

    public function __construct(private HttpClientInterface $http, private string $analyserUrl)
    {
    }

    /** @throws AnalyserDown */
    public function analyse(string $audio): ?AudioFeatures
    {
        $requestId = Uuid::v7()->toRfc4122();
        try {
            $response = $this->http->request('POST', rtrim($this->analyserUrl, '/').'/analyse', [
                'body' => $audio,
                'headers' => ['Content-Type' => 'application/octet-stream', 'X-Request-Id' => $requestId],
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
            $status = $response->getStatusCode();
            if (422 === $status) {
                return null;
            }
            if (200 !== $status) {
                throw new AnalyserDown(\sprintf('The analyser answered %d to analysis %s.', $status, $requestId));
            }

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
            $key = $answer['key'];
            $bpm = $answer['bpm'];
            if ((null !== $key && !\is_string($key)) || (null !== $bpm && !\is_int($bpm) && !\is_float($bpm))) {
                throw new \UnexpectedValueException('a key or bpm of the wrong type');
            }

            return new AudioFeatures(null === $key ? null : CamelotKey::fromString($key), null === $bpm ? null : new Bpm((float) $bpm));
        } catch (\JsonException|\UnexpectedValueException|InvalidValue $unexpected) {
            throw new AnalyserDown(\sprintf('The analyser answered analysis %s with %s: %s', $requestId, $body, $unexpected->getMessage()), previous: $unexpected);
        }
    }
}
