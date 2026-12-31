<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Application\Port\Player;
use App\Playback\Application\Port\UnknownDevice;
use App\Playback\Application\Port\VolumeNotAllowed;
use App\Playback\Domain\Device;
use App\Playback\Domain\DeviceKind;
use App\Playback\Domain\NowPlaying;
use App\Playback\Domain\PlayingItem;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Domain\VolumePercent;

/**
 * The DJ's Spotify app as the Player, through the Web API's player commands. A track played in a playlist goes as the
 * playlist's `context_uri` with the track as `offset`, so the playlist and the DJ's transitions go on after it; on its
 * own it goes by its uri. Spotify answers 404 with the reason NO_ACTIVE_DEVICE when no device of the DJ's is active,
 * also when the DJ's Spotify app is open but has not played since it started, the common case at the start of a
 * session. So play asks for the DJ's devices once and retries on the first that takes commands: one extra call after a
 * refusal, never a poll. Pause, seek, resume and the volume do not wake one: for them that refusal is NoActiveDevice
 * straight away. What plays is read with one `GET me/player`, the DJ's devices with one `GET me/player/devices`, only
 * when Flowkey asks at their moment (Player). Spotify's device `type` folds into the kinds the bar shows (DeviceKind);
 * a device without an id (some restricted speakers) cannot be addressed, so it is left out.
 */
final readonly class SpotifyPlayer implements Player
{
    private const string NO_ACTIVE_DEVICE = 'NO_ACTIVE_DEVICE';
    private const string VOLUME_CONTROL_DISALLOW = 'VOLUME_CONTROL_DISALLOW';
    private const string SOURCE = 'spotify';

    /** Spotify's device types, lowercased, by the kind the bar shows; any other type is Other. */
    private const array KINDS = [
        'computer' => DeviceKind::Computer,
        'smartphone' => DeviceKind::Phone,
        'tablet' => DeviceKind::Phone,
        'speaker' => DeviceKind::Speaker,
        'avr' => DeviceKind::Speaker,
        'audiodongle' => DeviceKind::Speaker,
        'castaudio' => DeviceKind::Speaker,
        'tv' => DeviceKind::Tv,
        'stb' => DeviceKind::Tv,
        'castvideo' => DeviceKind::Tv,
    ];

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

    /**
     * A 403 means Spotify is paused already: the DJ paused it outside Flowkey (a media key, their phone) while the bar
     * still played. The state pause asks for holds, so it is done, and the bar gets right again. It is no missing
     * Premium: play would have been refused first.
     */
    public function pause(): void
    {
        try {
            $this->command('me/player/pause', [], null);
        } catch (SpotifyRefused $refused) {
            if (403 !== $refused->status) {
                throw $refused;
            }
        }
    }

    public function seek(PositionMs $to): void
    {
        $this->command('me/player/seek', ['position_ms' => $to->value], null);
    }

    /** Play without a body: Spotify goes on in its own context and queue, where it paused. */
    public function resume(): void
    {
        $this->command('me/player/play', [], null);
    }

    /**
     * Spotify answers 204 when nothing plays or no device is active, and no item for an ad or in a private session: all
     * of them nothing. Episodes are asked for too, so one plays as an item without a track reference.
     */
    public function now(): ?NowPlaying
    {
        $state = $this->api->get('me/player', ['additional_types' => 'episode']);
        $item = SpotifyJson::optionalObjectIn($state, 'item');
        if (null === $item) {
            return null;
        }
        $progress = null === ($state['progress_ms'] ?? null) ? 0 : SpotifyJson::int($state, 'progress_ms');
        $context = SpotifyJson::optionalObjectIn($state, 'context');
        $playlist = self::playlist($context);
        $device = SpotifyJson::optionalObjectIn($state, 'device');

        return new NowPlaying(self::item($item), new PositionMs($progress), SpotifyJson::bool($state, 'is_playing'), $playlist,
            null !== $context && null === $playlist, null === $device ? null : self::device($device));
    }

    public function devices(): array
    {
        return array_values(array_filter(array_map(self::device(...), SpotifyJson::objectsIn($this->api->get('me/player/devices'), 'devices'))));
    }

    /**
     * Without `play`, Spotify keeps it playing or paused as it was. A 404 for any other reason than no active device is
     * a device Spotify does not find (any more).
     *
     * @throws UnknownDevice  a 404 for another reason than NO_ACTIVE_DEVICE
     * @throws NoActiveDevice when Spotify names that reason
     * @throws SpotifyRefused any other refusal
     */
    public function playOn(string $deviceId): void
    {
        try {
            $this->command('me/player', [], ['device_ids' => [$deviceId]]);
        } catch (SpotifyRefused $refused) {
            throw 404 === $refused->status ? new UnknownDevice($refused->getMessage(), previous: $refused) : $refused;
        }
    }

    /**
     * Spotify refuses a device that sets its own volume (many phones) with the reason VOLUME_CONTROL_DISALLOW.
     *
     * @throws VolumeNotAllowed when Spotify names that reason
     * @throws NoActiveDevice   when Spotify names that reason
     * @throws SpotifyRefused   any other refusal
     */
    public function setVolume(VolumePercent $to): void
    {
        try {
            $this->command('me/player/volume', ['volume_percent' => $to->value], null);
        } catch (SpotifyRefused $refused) {
            throw self::VOLUME_CONTROL_DISALLOW === $refused->reason ? new VolumeNotAllowed($refused->getMessage(), previous: $refused) : $refused;
        }
    }

    /**
     * A device as Spotify describes it, or null without an id. Its volume only when it takes one (`supports_volume`, a
     * number). Lenient, as play's wake-up and the question on focus depend on it: without a type it is Other, without a
     * name it has an empty one.
     *
     * @param array<string, mixed> $device
     */
    private static function device(array $device): ?Device
    {
        $id = SpotifyJson::optionalString($device, 'id');
        if (null === $id) {
            return null;
        }
        $percent = $device['volume_percent'] ?? null;
        $volume = SpotifyJson::bool($device, 'supports_volume') && \is_int($percent) ? new VolumePercent($percent) : null;
        $type = strtolower(SpotifyJson::optionalString($device, 'type') ?? '');

        return new Device($id, SpotifyJson::optionalString($device, 'name') ?? '', self::KINDS[$type] ?? DeviceKind::Other,
            SpotifyJson::bool($device, 'is_active'), !SpotifyJson::bool($device, 'is_restricted'), $volume);
    }

    /**
     * A track by its id; an episode with its show as the artist; a local file has no id, so neither has a reference.
     *
     * @param array<string, mixed> $item
     */
    private static function item(array $item): PlayingItem
    {
        $episode = 'episode' === ($item['type'] ?? null);
        $id = SpotifyJson::optionalString($item, 'id');
        $show = $episode ? SpotifyJson::optionalObjectIn($item, 'show') : null;
        $artists = $episode
            ? (null === $show ? [] : [SpotifyJson::text($show, 'name')])
            : array_map(static fn (array $artist): string => SpotifyJson::text($artist, 'name'), SpotifyJson::objectsIn($item, 'artists'));

        return new PlayingItem($episode || null === $id ? null : new TrackReference(self::SOURCE, $id), SpotifyJson::text($item, 'name'), $artists,
            SpotifyJson::int($item, 'duration_ms'));
    }

    /**
     * Only a playlist is a context Flowkey knows; its id is the last part of the uri (spotify:playlist:<id>, or the
     * older spotify:user:<user>:playlist:<id>).
     *
     * @param array<string, mixed>|null $context
     */
    private static function playlist(?array $context): ?PlaylistContext
    {
        if (null === $context || 'playlist' !== ($context['type'] ?? null)) {
            return null;
        }

        return new PlaylistContext(self::SOURCE, array_last(explode(':', SpotifyJson::string($context, 'uri'))));
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $json
     *
     * @throws NoActiveDevice when Spotify names that reason
     * @throws SpotifyRefused  any other refusal, with its reason
     */
    private function command(string $path, array $query, ?array $json): void
    {
        try {
            $this->api->put($path, $query, $json);
        } catch (SpotifyRefused $refused) {
            throw self::NO_ACTIVE_DEVICE === $refused->reason ? new NoActiveDevice($refused->getMessage(), previous: $refused) : $refused;
        }
    }

    /** The first of the DJ's devices that takes commands: a restricted one (some speakers and TVs) accepts none. */
    private function deviceToWake(): ?string
    {
        foreach ($this->devices() as $device) {
            if ($device->takesCommands) {
                return $device->id;
            }
        }

        return null;
    }
}
