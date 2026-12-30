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
 * A refused read goes on once the window has room for $resumeMargin calls again, not at the first call that leaves it:
 * so it reads on for a while instead of waking for every call that leaves. Her own calls are never refused here, only
 * counted, so they can take the window past the ceiling. SpotifyApi uses it, and the fake music source the same way.
 *
 * A read's own overshoot is small: SpotifyApi checks before a single request and before the first page of a list, not
 * before the further pages of a list it started (at most one list over), and counting and sending are not one
 * transaction (one worker: one call). The room above the ceiling absorbs both.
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
        private int $resumeMargin,
    ) {
        if ($readCeiling < 1) {
            throw new \InvalidArgumentException(\sprintf('The read ceiling is at least one call, not %d.', $readCeiling));
        }
        if ($resumeMargin < 1 || $resumeMargin > $readCeiling) {
            throw new \InvalidArgumentException(\sprintf('The resume margin is 1 to %d calls, not %d.', $readCeiling, $resumeMargin));
        }
    }

    /**
     * Before a call: a library read's call is not sent while the window is full.
     *
     * @param string $call the call that would go, for the log: GET /v1/me/playlists
     *
     * @throws ReadBudgetUsed with the moment the window has room for the margin again
     */
    public function check(string $call): void
    {
        if (!$this->acting->readsLibrary()) {
            return;
        }
        $now = $this->clock->now();
        // Calls leave the window oldest first; once only the newest $readCeiling - $resumeMargin are left, there is room
        // for the margin. With fewer than that in the window there is room now, else the count tells.
        $lastToLeave = $this->calls->newestSince($this->windowStart($now), $this->readCeiling - $this->resumeMargin + 1);
        if (null === $lastToLeave) {
            return;
        }
        $inWindow = $this->callsInWindow();
        if ($inWindow < $this->readCeiling) {
            return;
        }
        $roomAt = new \DateTimeImmutable('@'.(int) ceil((float) $lastToLeave->format('U.u') + self::WINDOW_SECONDS))->setTimezone($now->getTimezone());
        $this->logger->info('read_budget.full', ['call' => $call, 'calls_in_window' => $inWindow, 'ceiling' => $this->readCeiling, 'room_at' => $roomAt->format(\DATE_ATOM)]);

        throw new ReadBudgetUsed(
            $roomAt->getTimestamp() - $now->getTimestamp(), // rounded up: $roomAt is a whole second
            $roomAt,
            \sprintf('The library reads used their %d calls of the last 24 hours: %s is not sent until %s.', $this->readCeiling, $call, $roomAt->format(\DATE_ATOM)),
        );
    }

    /**
     * A call was sent: it counts for the next 24 hours. Best effort: the source has answered by then, and may have applied
     * her change, so a count that fails is logged and the call goes on (failing it would have her make the change again).
     */
    public function called(): void
    {
        $now = $this->clock->now();
        try {
            $this->calls->record($now, $this->windowStart($now));
        } catch (\Exception $failed) {
            $this->logger->warning('read_budget.count_failed', ['exception' => $failed::class, 'message' => $failed->getMessage()]);
        }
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
