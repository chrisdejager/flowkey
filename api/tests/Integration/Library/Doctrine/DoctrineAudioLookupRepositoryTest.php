<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\AudioLookup\LookupState;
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
}
