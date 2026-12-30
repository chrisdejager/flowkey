<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Doctrine\Types;

use App\Library\Domain\LabelId;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\RecordingId;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\SnapshotId;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Doctrine\Types\LabelIdType;
use App\Library\Infrastructure\Doctrine\Types\LibraryReadIdType;
use App\Library\Infrastructure\Doctrine\Types\PlaylistIdType;
use App\Library\Infrastructure\Doctrine\Types\RecordingIdType;
use App\Library\Infrastructure\Doctrine\Types\SnapshotIdType;
use App\Library\Infrastructure\Doctrine\Types\UserIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TypesTest extends TestCase
{
    private const string UUID = '019ab0c0-1111-7000-8000-000000000001';

    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->platform = new PostgreSQLPlatform();
    }

    #[Test]
    public function a_user_id_is_stored_as_its_uuid_and_read_back(): void
    {
        $type = new UserIdType();

        self::assertSame(self::UUID, $type->convertToDatabaseValue(UserId::fromString(self::UUID), $this->platform));
        self::assertSame(self::UUID, $type->convertToDatabaseValue(self::UUID, $this->platform));
        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame(self::UUID, $type->convertToPHPValue(self::UUID, $this->platform)?->toString());
        self::assertNull($type->convertToPHPValue(null, $this->platform));
    }

    #[Test]
    public function a_playlist_id_is_stored_as_its_uuid_and_read_back(): void
    {
        $type = new PlaylistIdType();

        self::assertSame(self::UUID, $type->convertToDatabaseValue(PlaylistId::fromString(self::UUID), $this->platform));
        self::assertSame(self::UUID, $type->convertToDatabaseValue(self::UUID, $this->platform));
        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame(self::UUID, $type->convertToPHPValue(self::UUID, $this->platform)?->toString());
        self::assertNull($type->convertToPHPValue(null, $this->platform));
    }

    #[Test]
    public function a_label_id_is_stored_as_its_uuid_and_read_back(): void
    {
        $type = new LabelIdType();

        self::assertSame(self::UUID, $type->convertToDatabaseValue(LabelId::fromString(self::UUID), $this->platform));
        self::assertSame(self::UUID, $type->convertToDatabaseValue(self::UUID, $this->platform));
        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame(self::UUID, $type->convertToPHPValue(self::UUID, $this->platform)?->toString());
        self::assertNull($type->convertToPHPValue(null, $this->platform));
    }

    #[Test]
    public function a_recording_id_is_stored_as_its_uuid_and_read_back(): void
    {
        $type = new RecordingIdType();

        self::assertSame(self::UUID, $type->convertToDatabaseValue(RecordingId::fromString(self::UUID), $this->platform));
        self::assertSame(self::UUID, $type->convertToDatabaseValue(self::UUID, $this->platform));
        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame(self::UUID, $type->convertToPHPValue(self::UUID, $this->platform)?->toString());
        self::assertNull($type->convertToPHPValue(null, $this->platform));
    }

    #[Test]
    public function a_snapshot_id_is_stored_as_text_and_read_back(): void
    {
        $type = new SnapshotIdType();

        self::assertSame('s1', $type->convertToDatabaseValue(new SnapshotId('s1'), $this->platform));
        self::assertSame('s1', $type->convertToDatabaseValue('s1', $this->platform));
        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame('s1', $type->convertToPHPValue('s1', $this->platform)?->value);
        self::assertNull($type->convertToPHPValue(null, $this->platform));
    }

    #[Test]
    public function a_library_read_id_is_stored_as_its_uuid_and_read_back(): void
    {
        $type = new LibraryReadIdType();

        self::assertSame(self::UUID, $type->convertToDatabaseValue(LibraryReadId::fromString(self::UUID), $this->platform));
        self::assertSame(self::UUID, $type->convertToDatabaseValue(self::UUID, $this->platform));
        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame(self::UUID, $type->convertToPHPValue(self::UUID, $this->platform)?->toString());
        self::assertNull($type->convertToPHPValue(null, $this->platform));
    }

    #[Test]
    public function other_values_are_refused_both_ways_and_the_refusal_names_what_is_taken(): void
    {
        $types = [UserId::class => new UserIdType(), PlaylistId::class => new PlaylistIdType(), LabelId::class => new LabelIdType(),
            RecordingId::class => new RecordingIdType(), SnapshotId::class => new SnapshotIdType(), LibraryReadId::class => new LibraryReadIdType()];
        foreach ($types as $id => $type) {
            foreach ([
                'null, string, '.$id => fn () => $type->convertToDatabaseValue(42, $this->platform),
                'null, string' => fn () => $type->convertToPHPValue(42, $this->platform),
            ] as $taken => $convert) {
                try {
                    $convert();
                    self::fail($type::class.' should refuse 42.');
                } catch (InvalidType $refused) {
                    self::assertStringEndsWith("Expected one of the following types: {$taken}.", $refused->getMessage());
                }
            }
        }
    }
}
