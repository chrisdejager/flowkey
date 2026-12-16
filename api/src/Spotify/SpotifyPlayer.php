<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Application\Port\Player;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;

/**
 * Her Spotify app as the Player, through the Web API's player commands. A track played in a playlist goes as the
 * playlist's `context_uri` with the track as `offset`, so the playlist and her transitions go on after it; on its own
 * it goes by its uri. Spotify answers 404 (NO_ACTIVE_DEVICE) when no device of hers is active, also when her Spotify
 * app is open but has not played since it started, the common case at the start of a session. So play asks for her
 * devices once and retries on the first that takes commands: one extra call after a refusal, never a poll. Pause
 * and seek have nothing to wake: their 404 is NoActiveDevice straight away.
 */
final readonly class SpotifyPlayer implements Player
{
    public function __construct(private SpotifyApi $api)
    {
    }

    public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void
    {
        $uri = 'spotify:track:'.$track->externalId;
        $what = null === $in ? ['uris' => [$uri]] : ['context_uri' => 'spotify:playlist:'.$in->externalId, 'offset' => ['uri' => $uri]];
        $body = $what + ['position_ms' => $at->value];
        try {
            $this->command('me/player/play', [], $body);
        } catch (NoActiveDevice $none) {
            $this->command('me/player/play', ['device_id' => $this->deviceToWake() ?? throw $none], $body);
        }
    }

    public function pause(): void
    {
        $this->command('me/player/pause', [], null);
    }

    public function seek(PositionMs $to): void
    {
        $this->command('me/player/seek', ['position_ms' => $to->value], null);
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $json
     *
     * @throws NoActiveDevice on a 404, what the player endpoints answer when no device of hers is active
     */
    private function command(string $path, array $query, ?array $json): void
    {
        try {
            $this->api->put($path, $query, $json);
        } catch (SpotifyRefused $refused) {
            throw 404 === $refused->status ? new NoActiveDevice($refused->getMessage(), previous: $refused) : $refused;
        }
    }

    /** The first of her devices that takes commands: a restricted one (some speakers and TVs) accepts none. */
    private function deviceToWake(): ?string
    {
        foreach (SpotifyJson::objectsIn($this->api->get('me/player/devices'), 'devices') as $device) {
            $id = SpotifyJson::optionalString($device, 'id');
            if (null !== $id && !SpotifyJson::bool($device, 'is_restricted')) {
                return $id;
            }
        }

        return null;
    }
}
