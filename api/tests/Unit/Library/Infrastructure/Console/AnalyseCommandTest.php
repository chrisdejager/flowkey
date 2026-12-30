<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Console;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Application\Port\FoundFeatures;
use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Infrastructure\Console\AnalyseCommand;
use App\Tests\Support\InMemoryAudioFeatureStore;
use App\Tests\Support\ScriptedAudioFeatureProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

final class AnalyseCommandTest extends TestCase
{
    private const string ID = '0195f3a0-0000-7000-8000-000000000001';
    private const string OTHER = '0195f3a0-0000-7000-8000-000000000002';

    #[Test]
    public function the_recording_with_the_isrc_goes_through_the_key_bpm_sources_and_its_answer_is_shown_not_stored(): void
    {
        $store = self::store();
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer(
            [self::ID => new FoundFeatures(CamelotKey::fromString('8A'), 'deezer_preview/essentia-1', new Bpm(120.4), 'deezer_preview/essentia-1')], []));

        [$exit, $output] = self::analyse($store, $provider, 'gbduw0000059');

        self::assertSame(Command::SUCCESS, $exit);
        self::assertSame([[self::ID]], $provider->asked);
        self::assertStringContainsString('Harder, Better, Faster, Stronger by Daft Punk (ISRC GBDUW0000059, recording '.self::ID.')', $output);
        self::assertStringContainsString('Key 8A (deezer_preview/essentia-1), BPM 120.4 (deezer_preview/essentia-1). Nothing stored.', $output);
        self::assertSame([], $store->saved);
    }

    #[Test]
    public function a_value_no_source_found_is_shown_as_unknown(): void
    {
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer([self::ID => new FoundFeatures(null, null, new Bpm(99.0), 'fake')], []));

        self::assertStringContainsString('Key unknown, BPM 99 (fake).', self::analyse(self::store(), $provider, 'GBDUW0000059')[1]);
    }

    #[Test]
    public function a_recording_no_source_knows_is_not_found(): void
    {
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer([], [self::ID => 'deezer_preview/essentia-1']));

        [$exit, $output] = self::analyse(self::store(), $provider, 'GBDUW0000059');

        self::assertSame(Command::SUCCESS, $exit);
        self::assertStringContainsString('Not found (deezer_preview/essentia-1). Nothing stored.', $output);
    }

    #[Test]
    public function a_source_that_cannot_answer_now_is_not_shown_as_not_found(): void
    {
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer([], [],
            new AudioSourceUnavailable('deezer_preview/essentia-1', true, new \DateTimeImmutable('2026-12-29T10:15:00+00:00'))));

        [$exit, $output] = self::analyse(self::store(), $provider, 'GBDUW0000059');

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('deezer_preview/essentia-1 cannot answer now; try again after 2026-12-29T10:15:00+00:00. Its log line says why.', $output);
        self::assertStringNotContainsString('Not found', $output);
    }

    #[Test]
    public function an_isrc_no_recording_has_is_refused(): void
    {
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer([], []));

        [$exit, $output] = self::analyse(self::store(), $provider, 'NLA000000009');

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('No recording in the library has ISRC NLA000000009.', $output);
        self::assertSame([], $provider->asked);
    }

    #[Test]
    public function a_recording_without_an_isrc_is_named_by_artist_and_title(): void
    {
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer([], [self::OTHER => 'deezer_preview/essentia-1']));

        [$exit, $output] = self::analyse(self::store(), $provider, ' kay  -  copper - live ');

        self::assertSame(Command::SUCCESS, $exit);
        self::assertSame([[self::OTHER]], $provider->asked, 'the title is all that follows the first dash');
        self::assertStringContainsString('Copper - Live by Ilse Dun, Kay (no ISRC, recording '.self::OTHER.')', $output);
    }

    #[Test]
    public function an_artist_and_title_no_recording_has_is_refused(): void
    {
        [$exit, $output] = self::analyse(self::store(), new ScriptedAudioFeatureProvider(new LookupAnswer([], [])), 'Kay - Copper');

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('No recording in the library is "Copper" by Kay.', $output);
    }

    #[Test]
    public function without_a_key_bpm_source_nothing_is_asked(): void
    {
        [$exit, $output] = self::analyse(self::store(), null, 'GBDUW0000059');

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('No key/BPM source is enabled here (FLOWKEY_AUDIO_SOURCES).', $output);
    }

    private static function store(): InMemoryAudioFeatureStore
    {
        return new InMemoryAudioFeatureStore([new RecordingLookup(RecordingId::fromString(self::ID), new TrackReference(Source::Spotify, 'track-1'),
            'GBDUW0000059', 'Harder, Better, Faster, Stronger', ['Daft Punk'], 224_000),
            new RecordingLookup(RecordingId::fromString(self::OTHER), new TrackReference(Source::Spotify, 'track-2'), null, 'Copper - Live', ['Ilse Dun', 'Kay'], 200_000)]);
    }

    /** @return array{int, string} */
    private static function analyse(InMemoryAudioFeatureStore $store, ?AudioFeatureProvider $provider, string $recording): array
    {
        $output = new BufferedOutput();
        $exit = new AnalyseCommand($store, $provider)(new SymfonyStyle(new ArrayInput([]), $output), $recording);

        return [$exit, (string) preg_replace('/\s+/', ' ', $output->fetch())];
    }
}
