<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\AudioLookup\LookupState;
use App\Library\Domain\AudioLookup\LookupWaitReason;
use App\Library\Infrastructure\Doctrine\DoctrineAudioLookupRepository;
use App\Shared\Infrastructure\DbalTransaction;
use App\Tests\Integration\DatabaseTestCase;
use Doctrine\ORM\TransactionRequiredException;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineAudioLookupRepositoryTest extends DatabaseTestCase
{
    #[Test]
    public function the_lookup_starts_idle_and_keeps_what_was_saved(): void
    {
        $repository = new DoctrineAudioLookupRepository($this->entityManager());
        $transaction = new DbalTransaction($this->connection());

        $transaction->run(function () use ($repository): void {
            $lookup = $repository->get();
            self::assertSame(LookupState::Idle, $lookup->state());
            self::assertSame(1, $lookup->id());
            $lookup->queue(new \DateTimeImmutable('2026-12-29T10:00:00+00:00'));
            $repository->save($lookup);
        });

        self::assertSame([['queued', '2026-12-29 10:00:00+00']], $this->connection()->fetchAllNumeric('SELECT state, updated_at FROM audio_lookup'));
    }

    #[Test]
    public function a_waiting_lookup_keeps_its_moment_and_reason_and_a_running_one_has_none(): void
    {
        $repository = new DoctrineAudioLookupRepository($this->entityManager());
        $transaction = new DbalTransaction($this->connection());
        $now = new \DateTimeImmutable('2026-12-29T10:00:00+00:00');

        $transaction->run(static function () use ($repository, $now): void {
            $lookup = $repository->get();
            $lookup->queue($now);
            $lookup->started($now);
            $lookup->waitUntil(new \DateTimeImmutable('2026-12-29T10:15:00.2+00:00'), LookupWaitReason::SourceDown, $now);
            $repository->save($lookup);
        });
        self::assertSame([['waiting', '2026-12-29 10:15:01+00', 'source_down']], $this->rows());

        $this->entityManager()->clear();
        $transaction->run(static function () use ($repository): void {
            $lookup = $repository->get();
            self::assertSame(LookupWaitReason::SourceDown, $lookup->waitReason());
            $resumesAt = $lookup->resumesAt() ?? throw new \LogicException('it waits');
            self::assertTrue($lookup->waitsStill($resumesAt->modify('-1 second')));
            $lookup->started($resumesAt);
            $repository->save($lookup);
        });
        self::assertSame([['running', null, null]], $this->rows());
    }

    #[Test]
    public function it_is_read_anew_as_another_process_left_it(): void
    {
        $repository = new DoctrineAudioLookupRepository($this->entityManager());
        $transaction = new DbalTransaction($this->connection());
        $transaction->run(static fn () => $repository->get());

        $this->connection()->executeStatement("UPDATE audio_lookup SET state = 'running'");

        self::assertSame(LookupState::Running, $transaction->run(static fn () => $repository->get()->state()));
    }

    #[Test]
    public function it_is_read_only_inside_a_transaction_which_holds_its_lock(): void
    {
        $this->expectException(TransactionRequiredException::class);

        new DoctrineAudioLookupRepository($this->entityManager())->get();
    }

    /** @return list<list<mixed>> */
    private function rows(): array
    {
        return $this->connection()->fetchAllNumeric('SELECT state, resumes_at, wait_reason FROM audio_lookup');
    }
}
