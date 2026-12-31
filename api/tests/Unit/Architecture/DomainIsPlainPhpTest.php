<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The rules of AGENTS.md that the code structure must keep: domain and application code are plain PHP (framework at
 * the edges only), and the contexts Library, Playback and Account do not depend on each other (architecture, decision
 * 1). Only UI layers compose: Account's (the login queues a library read, /api/me tells whether the DJ's library is
 * read) and Playback's, narrowly (playing in a playlist looks up the playlist's source reference with Library's
 * queries). One exception, on purpose: the fake-data tooling (the fake source's seed, FakeSourceSeed, like
 * FakeDataPurge) is an operation on the fake source and the database, not a use case, and a UI layer may use it from
 * another context's Infrastructure: Account's DemoReset seeds the fake source before it reads it for Test DJ. The fake
 * player names what plays from the fake source's catalog through a closure wired in services.yaml (FakeCatalog), so
 * neither names the other. The key/BPM sources (AudioSources, generic) stand behind Library's port
 * AudioFeatureProvider: Library names them only in its fake key/BPM source (FakeAudioSource, which reads the fake
 * source's state); they use only Library's port and domain values and Shared's technical building blocks (CallPacer),
 * and each source's own clients stay inside AudioSources.
 */
final class DomainIsPlainPhpTest extends TestCase
{
    private const string SRC = __DIR__.'/../../../src';

    #[Test]
    public function domain_uses_no_symfony_or_doctrine(): void
    {
        $files = [...self::files('*/Domain'), ...self::files('*/Application')];
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            self::assertSame([], self::namesStartingWith($file, ['Symfony\\', 'Doctrine\\']), $file);
        }
    }

    #[Test]
    public function library_and_playback_do_not_depend_on_each_other_but_for_playbacks_ui(): void
    {
        $library = self::files('Library');
        self::assertNotEmpty($library);

        foreach ($library as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\Playback\\']), $file);
        }
        $playback = [...self::files('Playback/Domain'), ...self::files('Playback/Application'), ...self::files('Playback/Infrastructure')];
        self::assertNotEmpty($playback);
        foreach ($playback as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\Library\\']), $file);
        }

        // Playback's UI reads Library's queries to play in a playlist (PlayController), and nothing else of Library.
        $ui = self::files('Playback/UI');
        self::assertNotEmpty($ui);
        foreach ($ui as $file) {
            $used = array_filter(self::namesStartingWith($file, ['App\\Library\\']), static fn (string $name): bool => !str_starts_with($name, 'App\\Library\\Application\\Query\\')
                && !\in_array($name, ['App\\Library\\Application\\Port\\CurrentUser', 'App\\Library\\Domain\\PlaylistId'], true));
            self::assertSame([], array_values($used), $file);
        }
    }

    #[Test]
    public function account_is_independent_but_for_its_ui(): void
    {
        $outside = [...self::files('Library'), ...self::files('Playback')];
        self::assertNotEmpty($outside);
        foreach ($outside as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\Account\\']), $file);
        }

        $account = [...self::files('Account/Domain'), ...self::files('Account/Application'), ...self::files('Account/Infrastructure')];
        self::assertNotEmpty($account);
        foreach ($account as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\Library\\', 'App\\Playback\\']), $file);
        }
    }

    #[Test]
    public function only_the_spotify_adapter_knows_spotify(): void
    {
        $outside = [...self::files('Library'), ...self::files('Playback'), ...self::files('Account'), ...self::files('Shared')];
        self::assertNotEmpty($outside);
        foreach ($outside as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\Spotify\\']), $file);
        }
    }

    #[Test]
    public function the_key_bpm_sources_stand_behind_librarys_port(): void
    {
        $library = array_filter(self::files('Library'), static fn (string $file): bool => !str_ends_with($file, '/Library/Infrastructure/Fake/FakeAudioSource.php'));
        $others = [...$library, ...self::files('Playback'), ...self::files('Account'), ...self::files('Shared'), ...self::files('Spotify')];
        self::assertNotEmpty($library);
        foreach ($others as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\AudioSources\\']), $file);
        }

        $sources = self::files('AudioSources');
        self::assertNotEmpty($sources);
        foreach ($sources as $file) {
            $used = array_filter(self::namesStartingWith($file, ['App\\']), static fn (string $name): bool => !str_starts_with($name.'\\', 'App\\AudioSources\\')
                && !str_starts_with($name, 'App\\Library\\Application\\Port\\') && !str_starts_with($name, 'App\\Library\\Domain\\')
                && !str_starts_with($name, 'App\\Shared\\'));
            self::assertSame([], array_values($used), $file);
        }

        // A source's own clients (Deezer, the analyser) are known only to the sources.
        $outside = array_diff(self::files('*'), $sources);
        self::assertNotEmpty($outside);
        foreach ($outside as $file) {
            self::assertSame([], self::namesStartingWith($file, ['App\\AudioSources\\Deezer\\', 'App\\AudioSources\\Analyser\\']), $file);
        }
    }

    #[Test]
    public function the_scan_sees_imports_and_fully_qualified_names(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'arch');
        self::assertIsString($file);
        file_put_contents($file, "<?php\nuse Symfony\\Component\\Uid\\Uuid;\nnew \\Doctrine\\ORM\\EntityManager();\n// Symfony\\Ignored in a comment\n");

        try {
            self::assertSame(['Symfony\\Component\\Uid\\Uuid', 'Doctrine\\ORM\\EntityManager'], self::namesStartingWith($file, ['Symfony\\', 'Doctrine\\']));
        } finally {
            unlink($file);
        }
    }

    /** @return list<string> the PHP files under src/<pattern>, recursively */
    private static function files(string $pattern): array
    {
        $files = [];
        foreach (glob(self::SRC.'/'.$pattern, \GLOB_ONLYDIR) ?: [] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && 'php' === $file->getExtension()) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }

    /**
     * Every class name in the code (imports and qualified names, not comments or strings) that starts with a prefix.
     *
     * @param list<string> $prefixes
     *
     * @return list<string>
     */
    private static function namesStartingWith(string $file, array $prefixes): array
    {
        $names = [];
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (\is_array($token) && \in_array($token[0], [\T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED], true)) {
                $name = ltrim($token[1], '\\');
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($name, $prefix)) {
                        $names[] = $name;
                    }
                }
            }
        }

        return $names;
    }
}
