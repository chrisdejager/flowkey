<?php

declare(strict_types=1);

namespace App\Account\UI\Console;

use App\Library\Application\Query\LibraryReadView;
use App\Library\Infrastructure\Fake\FakeSourceSeed;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Shared\Infrastructure\SourceCalls;
use Psr\Log\LoggerInterface;

/**
 * The demo goes back to how it was seeded: every night from the schedule `demo` in the worker (ResetDemoHandler), and by
 * hand with `flowkey:demo:reset`. It chains what `make fixtures` does: the fake source starts over with the made-up
 * library (FakeSourceSeed, which first purges every user of the fake source with all their rows, labels included: a
 * visitor who has the demo open is logged out), the fake player forgets what every user played, the calls to the fake
 * source start over (as in ReadForTestDjCommand), and Test DJ's library is read in the foreground (TestDjRead), so the next demo login lands in
 * a library that is ready. A step of a read queued before the reset finds its run gone and is dropped
 * (ReadLibraryHandler, library_read.gone). Account's UI, next to TestDjRead: only UI layers compose the contexts.
 * Only on the fake source: elsewhere the purge would be pointless and Test DJ's login would go to the real source.
 */
final readonly class DemoReset
{
    /** @param string $source FLOWKEY_SOURCE: fake or spotify */
    public function __construct(
        private FakeSourceSeed $seed,
        private FakePlayer $player,
        private SourceCalls $calls,
        private TestDjRead $read,
        private LoggerInterface $logger,
        private string $source,
    ) {
    }

    /**
     * @return LibraryReadView Test DJ's read of the made-up library, done
     *
     * @throws DemoResetFailed off the fake source (nothing changed), or when the DJ's read did not end done
     */
    public function __invoke(): LibraryReadView
    {
        if ('fake' !== $this->source) {
            throw new DemoResetFailed(\sprintf('The demo resets only on the fake source (FLOWKEY_SOURCE=fake), not on %s.', $this->source));
        }
        $this->seed->madeUp();
        $this->player->forgetAll();
        $this->calls->forgetAll();
        $read = ($this->read)();
        if ('done' !== $read->state) {
            throw new DemoResetFailed(\sprintf('Test DJ\'s read after the reset is %s%s.', $read->state, null === $read->error ? '' : ' ('.$read->error.')'));
        }
        $this->logger->info('demo.reset', ['playlists' => $read->playlistsDone]);

        return $read;
    }
}
