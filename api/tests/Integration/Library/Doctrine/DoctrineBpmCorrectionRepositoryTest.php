<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\BpmCorrection\BpmCorrection;
use App\Library\Domain\BpmFactor;
use App\Library\Domain\RecordingId;
use App\Library\Domain\UserId;
use App\Library\Infrastructure\Doctrine\DoctrineBpmCorrectionRepository;
use App\Library\Infrastructure\SeededCurrentUser;
use App\Tests\Integration\DatabaseTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineBpmCorrectionRepositoryTest extends DatabaseTestCase
{
    private const string RECORDING = '019ab0c0-3333-7000-8000-000000000001';
    private const string OTHER_RECORDING = '019ab0c0-3333-7000-8000-000000000002';

    private DoctrineBpmCorrectionRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DoctrineBpmCorrectionRepository($this->entityManager());
        foreach ([self::RECORDING, self::OTHER_RECORDING] as $recording) {
            $this->connection()->executeStatement("INSERT INTO recording (id, title, artists, duration_ms) VALUES (:id, :id, '{}', 1)", ['id' => $recording]);
        }
        $this->connection()->executeStatement('INSERT INTO app_user (id) VALUES (:id)', ['id' => self::OTHER_USER]);
    }

    #[Test]
    public function a_saved_correction_is_found_for_her_and_that_recording_only(): void
    {
        $this->repository->save(self::correction(SeededCurrentUser::ID, self::RECORDING, BpmFactor::Double));
        $this->entityManager()->clear();

        $found = $this->repository->find(UserId::fromString(SeededCurrentUser::ID), RecordingId::fromString(self::RECORDING));
        self::assertNotNull($found);
        self::assertSame(BpmFactor::Double, $found->factor());
        self::assertSame(SeededCurrentUser::ID, $found->userId()->toString());
        self::assertSame(self::RECORDING, $found->recordingId()->toString());
        self::assertSame(1, $found->version());
        self::assertNull($this->repository->find(UserId::fromString(SeededCurrentUser::ID), RecordingId::fromString(self::OTHER_RECORDING)));
        self::assertNull($this->repository->find(UserId::fromString(self::OTHER_USER), RecordingId::fromString(self::RECORDING)));
    }

    #[Test]
    public function the_factor_is_stored_as_the_number_sql_multiplies_by(): void
    {
        $this->repository->save(self::correction(SeededCurrentUser::ID, self::RECORDING, BpmFactor::Half));

        self::assertSame(0.5, $this->connection()->fetchOne('SELECT factor FROM bpm_correction'));
    }

    #[Test]
    public function a_changed_factor_is_saved_with_a_new_version(): void
    {
        $this->repository->save(self::correction(SeededCurrentUser::ID, self::RECORDING, BpmFactor::Double));
        $this->entityManager()->clear();
        $correction = $this->repository->find(UserId::fromString(SeededCurrentUser::ID), RecordingId::fromString(self::RECORDING));
        self::assertNotNull($correction);

        $correction->changeTo(BpmFactor::Half);
        $this->repository->save($correction);
        $this->entityManager()->clear();

        $found = $this->repository->find(UserId::fromString(SeededCurrentUser::ID), RecordingId::fromString(self::RECORDING));
        self::assertNotNull($found);
        self::assertSame(BpmFactor::Half, $found->factor());
        self::assertSame(2, $found->version());
    }

    #[Test]
    public function a_removed_correction_is_gone_and_others_stay(): void
    {
        $this->repository->save(self::correction(SeededCurrentUser::ID, self::RECORDING, BpmFactor::Double));
        $this->repository->save(self::correction(self::OTHER_USER, self::RECORDING, BpmFactor::Half));
        $correction = $this->repository->find(UserId::fromString(SeededCurrentUser::ID), RecordingId::fromString(self::RECORDING));
        self::assertNotNull($correction);

        $this->repository->remove($correction);
        $this->entityManager()->clear();

        self::assertNull($this->repository->find(UserId::fromString(SeededCurrentUser::ID), RecordingId::fromString(self::RECORDING)));
        self::assertNotNull($this->repository->find(UserId::fromString(self::OTHER_USER), RecordingId::fromString(self::RECORDING)));
    }

    #[Test]
    public function a_correction_needs_a_known_recording(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->repository->save(self::correction(SeededCurrentUser::ID, '019ab0c0-3333-7000-8000-0000000000ff', BpmFactor::Double));
    }

    private static function correction(string $user, string $recording, BpmFactor $factor): BpmCorrection
    {
        return BpmCorrection::of(UserId::fromString($user), RecordingId::fromString($recording), $factor);
    }
}
