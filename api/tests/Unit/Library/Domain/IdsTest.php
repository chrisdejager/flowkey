<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\LabelId;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\PlaylistId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IdsTest extends TestCase
{
    private const string UUID = '019ab0c0-1111-7000-8000-000000000001';

    #[Test]
    public function a_library_read_id_holds_a_uuid_also_as_string(): void
    {
        $id = LibraryReadId::fromString(self::UUID);

        self::assertSame(self::UUID, $id->toString());
        self::assertSame(self::UUID, (string) $id);
    }

    #[Test]
    public function a_library_read_id_rejects_anything_else(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A library read id is a lowercase UUID, got "run-1".');

        LibraryReadId::fromString('run-1');
    }

    #[Test]
    public function a_playlist_id_holds_a_uuid_also_as_string(): void
    {
        $id = PlaylistId::fromString(self::UUID);

        self::assertSame(self::UUID, $id->toString());
        self::assertSame(self::UUID, (string) $id);
    }

    #[Test]
    public function a_playlist_id_rejects_anything_else(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A playlist id is a lowercase UUID, got "flowing_2025".');

        PlaylistId::fromString('flowing_2025');
    }

    #[Test]
    public function a_label_id_holds_a_uuid_also_as_string(): void
    {
        $id = LabelId::fromString(self::UUID);

        self::assertSame(self::UUID, $id->toString());
        self::assertSame(self::UUID, (string) $id);
    }

    #[Test]
    public function a_label_id_rejects_anything_else(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A label id is a lowercase UUID, got "flowing".');

        LabelId::fromString('flowing');
    }
}
