<?php

declare(strict_types=1);

namespace App\Account\UI\Console;

use App\Shared\Infrastructure\SourceCalls;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Right after `flowkey:fake-source:seed` (make fixtures, make setup, a preview's first start): Test DJ logs in and
 * their library is read in the foreground (TestDjRead), so the demo login lands in a library that is ready. Only on the
 * fake source, whose login and library these are. The calls to the fake source start over first
 * (SourceCalls::forgetAll): every seed is read once more, and a few in a day would otherwise use up the reads' daily
 * budget and leave the read waiting.
 */
#[AsCommand('flowkey:fake-source:read-for-test-dj', 'Log Test DJ in on the fake source and read their library in the foreground')]
final readonly class ReadForTestDjCommand
{
    /** @param string $source FLOWKEY_SOURCE: fake or spotify */
    public function __construct(private TestDjRead $read, private SourceCalls $calls, private string $source)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ('fake' !== $this->source) {
            $io->error(\sprintf('Only on the fake source (FLOWKEY_SOURCE=fake), not on %s: Test DJ is its login.', $this->source));

            return Command::FAILURE;
        }
        $this->calls->forgetAll();
        $read = ($this->read)();
        if ('done' !== $read->state) {
            $io->error(\sprintf('Test DJ\'s read is %s%s: the DJ reads their library at their login.', $read->state, null === $read->error ? '' : ' ('.$read->error.')'));

            return Command::FAILURE;
        }
        $io->success(\sprintf('Test DJ\'s library is read: %d playlists and their Liked songs.', $read->playlistsDone));

        return Command::SUCCESS;
    }
}
