<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\AudioSources\AudioSources;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Shared\Infrastructure\SourceAdapters;
use App\Spotify\SpotifyIdentityProvider;
use App\Spotify\SpotifyMusicSource;
use App\Spotify\SpotifyPlayer;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The container's adapters per FLOWKEY_SOURCE, as main (spotify) and every other environment (fake) get them. */
final class SourceAdaptersWiringTest extends KernelTestCase
{
    private const array SPOTIFY = ['FLOWKEY_SOURCE' => 'spotify', 'SPOTIFY_CLIENT_ID' => 'the-client-id',
        'SPOTIFY_REDIRECT_URI' => 'https://flowkey.example/api/auth/callback'];

    /** @var array<string, mixed> the settings of the test environment, back after the test */
    private array $settings = [];

    protected function setUp(): void
    {
        $this->settings = array_intersect_key($_ENV, self::SPOTIFY + ['FLOWKEY_AUDIO_SOURCES' => null]);
    }

    protected function tearDown(): void
    {
        $_ENV = $this->settings + $_ENV;
        parent::tearDown();
    }

    #[Test]
    public function spotify_gets_the_spotify_adapters_and_no_key_bpm_provider(): void
    {
        $_ENV = self::SPOTIFY + $_ENV;

        $adapters = $this->adapters();

        self::assertInstanceOf(SpotifyMusicSource::class, $adapters->musicSource());
        self::assertInstanceOf(SpotifyPlayer::class, $adapters->player());
        $identity = $adapters->identityProvider();
        self::assertInstanceOf(SpotifyIdentityProvider::class, $identity);
        self::assertStringContainsString('client_id=the-client-id&response_type=code&redirect_uri=https%3A%2F%2Fflowkey.example%2Fapi%2Fauth%2Fcallback', $identity->authorizeUrl('s', 'c'));
        self::assertNull($this->audioSources()->chain(), 'the fake key/BPM source of api/.env is left out on Spotify');
        self::assertFalse($adapters->isFake());
    }

    #[Test]
    public function fake_gets_the_fakes(): void
    {
        $adapters = $this->adapters();

        self::assertInstanceOf(FakeMusicSource::class, $adapters->musicSource());
        self::assertInstanceOf(FakePlayer::class, $adapters->player());
        self::assertInstanceOf(FakeIdentityProvider::class, $adapters->identityProvider());
        self::assertNotNull($this->audioSources()->chain());
    }

    #[Test]
    public function main_s_key_bpm_source_finds_the_preview_on_deezer(): void
    {
        $_ENV = self::SPOTIFY + ['FLOWKEY_AUDIO_SOURCES' => 'deezer_preview'] + $_ENV;
        self::bootKernel();
        $chain = $this->audioSources()->chain();
        self::assertNotNull($chain);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Tests never call Spotify or any other host: GET https://api.deezer.com/track/isrc:GBDUW0000059.');

        $chain->lookup([new RecordingLookup(RecordingId::fromString('0195f3a0-0000-7000-8000-000000000001'),
            new TrackReference(Source::Spotify, 'track-1'), 'GBDUW0000059', 'A track', ['An artist'], 200_000)]);
    }

    #[Test]
    public function no_test_reaches_spotify(): void
    {
        self::bootKernel();
        $client = self::getContainer()->get('spotify.api');
        self::assertInstanceOf(HttpClientInterface::class, $client);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Tests never call Spotify or any other host: GET https://api.spotify.com/v1/me.');

        $client->request('GET', 'me');
    }

    private function audioSources(): AudioSources
    {
        $sources = self::getContainer()->get(AudioSources::class);
        self::assertInstanceOf(AudioSources::class, $sources);

        return $sources;
    }

    private function adapters(): SourceAdapters
    {
        self::bootKernel();
        $adapters = self::getContainer()->get(SourceAdapters::class);
        self::assertInstanceOf(SourceAdapters::class, $adapters);

        return $adapters;
    }
}
