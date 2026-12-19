<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Application\ActingUser;
use App\Shared\Application\ReadBudgetUsed;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The music source's daily quota, shared out (Chris, 2026-12-19): Spotify allows an app a number of calls per 24 hours
 * (about 850 on 2026-12-19, then 429 QUOTA_EXCEEDED until 24 hours after the window's first call). Every call sent is
 * counted (called) in a rolling window of WINDOW_SECONDS, in every process (SourceCalls: the database). A library read's
 * call (ActingUser::readsLibrary) is refused while the window holds $readCeiling calls or more (check: ReadBudgetUsed),
 * so the reads use only what her own actions leave under the ceiling, and the rest of the quota stays free for those.
 * Her own calls are never refused here, only counted. SpotifyApi uses it, and the fake source the same way.
 *
 * Counting and sending are not one transaction: a call from php between the worker's check and its call can take the
 * window one call over the ceiling per read process (one worker: one call), which the room above the ceiling absorbs.
 */
final readonly class CallBudget
{
    public const int WINDOW_SECONDS = 86400;

    public function __construct(
        private SourceCalls $calls,
        private ActingUser $acting,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $readCeiling,
    ) {
        if ($readCeiling < 1) {
            throw new \InvalidArgumentException(\sprintf('The read ceiling is at least one call, not %d.', $readCeiling));
        }
    }

    /**
     * Before a call: a library read's call is not sent while the window is full.
     *
     * @param string $call the call that would go, for the log: GET /v1/me/playlists
     *
     * @throws ReadBudgetUsed with the moment enough calls have left the window for the read to call again
     */
    public function check(string $call): void
    {
        if (!$this->acting->readsLibrary()) {
            return;
        }
        $now = $this->clock->now();
        // Calls leave the window oldest first; once the newest $readCeiling - 1 are all that is left, there is room.
        $lastToLeave = $this->calls->newestSince($this->windowStart($now), $this->readCeiling);
        if (null === $lastToLeave) {
            return;
        }
        $roomAt = new \DateTimeImmutable('@'.(int) ceil((float) $lastToLeave->format('U.u') + self::WINDOW_SECONDS))->setTimezone($now->getTimezone());
        $this->logger->info('read_budget.full', ['call' => $call, 'calls_in_window' => $this->callsInWindow(), 'ceiling' => $this->readCeiling, 'room_at' => $roomAt->format(\DATE_ATOM)]);

        throw new ReadBudgetUsed(
            (int) ceil((float) $roomAt->format('U.u') - (float) $now->format('U.u')),
            $roomAt,
            \sprintf('The library reads used their %d calls of the last 24 hours: %s is not sent until %s.', $this->readCeiling, $call, $roomAt->format(\DATE_ATOM)),
        );
    }

    /** A call was sent: it counts for the next 24 hours. */
    public function called(): void
    {
        $now = $this->clock->now();
        $this->calls->record($now, $this->windowStart($now));
    }

    /** How many calls were sent in the last 24 hours (spotify.blocked logs it: the source's real quota). */
    public function callsInWindow(): int
    {
        return $this->calls->countSince($this->windowStart($this->clock->now()));
    }

    /**
     * Takes the window to the ceiling with calls that leave it in $seconds, so library reads wait until then (trying the
     * wait on the fake source: flowkey:read-budget:fill). Returns how many calls it added.
     */
    public function fill(int $seconds): int
    {
        $now = $this->clock->now();
        $missing = max(0, $this->readCeiling - $this->callsInWindow());
        if ($missing > 0) {
            $this->calls->record($this->windowStart($now)->modify(\sprintf('+%d seconds', $seconds)), $this->windowStart($now), $missing);
        }

        return $missing;
    }

    private function windowStart(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d seconds', self::WINDOW_SECONDS));
    }
}
