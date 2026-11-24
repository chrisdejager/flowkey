<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\Label\Label;
use App\Library\Domain\Label\LabelName;
use App\Library\Domain\LabelId;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\UserId;
use App\Library\Infrastructure\Doctrine\DoctrineLabelRepository;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Library\Infrastructure\SeededCurrentUser;
use App\Tests\Integration\DatabaseTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineLabelRepositoryTest extends DatabaseTestCase
{
    private const string FLOWING = '019ab0c0-2222-7000-8000-000000000001';
    private const string LYRISCH = '019ab0c0-2222-7000-8000-000000000002';
    private const string P1 = '019ab0c0-1111-7000-8000-000000000001';
    private const string P2 = '019ab0c0-1111-7000-8000-000000000002';

    private DoctrineLabelRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DoctrineLabelRepository($this->entityManager());
        $playlists = new DoctrinePlaylistRepository($this->entityManager());
        $playlists->save(self::playlist(self::P1, 'flowing_2025'));
        $playlists->save(self::playlist(self::P2, 'flowing_2026', 'Flowing 2026'));
    }

    #[Test]
    public function a_saved_label_is_found_with_everything_it_holds(): void
    {
        $label = self::label(self::FLOWING, 'Flowing', 3);
        $label->link(PlaylistId::fromString(self::P1));
        $label->link(PlaylistId::fromString(self::P2));
        $this->repository->save($label);
        $this->entityManager()->clear();

        $found = $this->repository->find(UserId::fromString(SeededCurrentUser::ID), LabelId::fromString(self::FLOWING));

        self::assertNotNull($found);
        self::assertSame('Flowing', $found->name()->value);
        self::assertSame(3, $found->sortOrder());
        self::assertSame(SeededCurrentUser::ID, $found->userId()->toString());
        self::assertSame(1, $found->version());
        self::assertEqualsCanonicalizing([self::P1, self::P2], array_map(static fn (PlaylistId $id): string => $id->toString(), $found->playlists()));
    }

    #[Test]
    public function a_label_is_hers_only(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER]);

        $this->repository->save(self::label(self::FLOWING, 'Flowing', 0, self::OTHER_USER));
        $this->entityManager()->clear();

        self::assertNull($this->repository->find(UserId::fromString(SeededCurrentUser::ID), LabelId::fromString(self::FLOWING)));
        self::assertNotNull($this->repository->find(UserId::fromString(self::OTHER_USER), LabelId::fromString(self::FLOWING)));
    }

    #[Test]
    public function linking_and_unlinking_after_a_reload_changes_only_that_row(): void
    {
        $label = self::label(self::FLOWING, 'Flowing', 0);
        $label->link(PlaylistId::fromString(self::P1));
        $this->repository->save($label);
        $this->entityManager()->clear();
        $loaded = $this->repository->find(UserId::fromString(SeededCurrentUser::ID), LabelId::fromString(self::FLOWING));
        self::assertNotNull($loaded);

        $loaded->link(PlaylistId::fromString(self::P2));
        $loaded->link(PlaylistId::fromString(self::P2));
        $this->repository->save($loaded);
        self::assertSame([self::P1, self::P2], $this->connection()->fetchFirstColumn('SELECT playlist_id FROM label_playlist ORDER BY id'));

        $loaded->unlink(PlaylistId::fromString(self::P1));
        $loaded->unlink(PlaylistId::fromString(self::P1));
        $this->repository->save($loaded);
        self::assertSame([self::P2], $this->connection()->fetchFirstColumn('SELECT playlist_id FROM label_playlist'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM label'));
    }

    #[Test]
    public function a_name_is_taken_regardless_of_case_but_not_by_the_label_itself_or_by_another_user(): void
    {
        $this->repository->save(self::label(self::FLOWING, 'Flowing', 0));
        $me = UserId::fromString(SeededCurrentUser::ID);
        $other = LabelId::fromString(self::LYRISCH);

        self::assertTrue($this->repository->nameTaken($me, new LabelName('flowing'), $other));
        self::assertFalse($this->repository->nameTaken($me, new LabelName('Lyrisch'), $other));
        self::assertFalse($this->repository->nameTaken($me, new LabelName('Flowing'), LabelId::fromString(self::FLOWING)), 'its own name');
        self::assertFalse($this->repository->nameTaken(UserId::fromString(self::OTHER_USER), new LabelName('Flowing'), $other), 'someone else');
    }

    #[Test]
    public function new_labels_go_to_the_end(): void
    {
        $me = UserId::fromString(SeededCurrentUser::ID);
        self::assertSame(0, $this->repository->nextSortOrder($me));

        $this->repository->save(self::label(self::FLOWING, 'Flowing', 0));
        self::assertSame(1, $this->repository->nextSortOrder($me));

        $this->repository->save(self::label(self::LYRISCH, 'Lyrisch', 4));
        self::assertSame(5, $this->repository->nextSortOrder($me));
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER]);
        self::assertSame(0, $this->repository->nextSortOrder(UserId::fromString(self::OTHER_USER)));
    }

    #[Test]
    public function the_database_refuses_the_same_name_twice_for_one_user(): void
    {
        $this->repository->save(self::label(self::FLOWING, 'Flowing', 0));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->repository->save(self::label(self::LYRISCH, 'FLOWING', 1));
    }

    private static function label(string $id, string $name, int $sortOrder, string $user = SeededCurrentUser::ID): Label
    {
        return Label::create(LabelId::fromString($id), UserId::fromString($user), new LabelName($name), $sortOrder);
    }
}
