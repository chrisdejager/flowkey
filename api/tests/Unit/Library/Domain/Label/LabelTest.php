<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Label;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\Label\InvalidLabelName;
use App\Library\Domain\Label\Label;
use App\Library\Domain\Label\LabelName;
use App\Library\Domain\LabelId;
use App\Library\Domain\PlaylistId;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LabelTest extends TestCase
{
    private const string LABEL = '019ab0c0-2222-7000-8000-000000000001';
    private const string USER = '019ab0c0-0000-7000-8000-000000000001';
    private const string P1 = '019ab0c0-1111-7000-8000-000000000001';
    private const string P2 = '019ab0c0-1111-7000-8000-000000000002';

    #[Test]
    public function a_new_label_has_its_name_owner_and_place_and_no_playlists(): void
    {
        $label = self::label();

        self::assertSame(self::LABEL, $label->id()->toString());
        self::assertSame(self::USER, $label->userId()->toString());
        self::assertSame('Flowing', $label->name()->value);
        self::assertSame(2, $label->sortOrder());
        self::assertSame([], $label->playlists());
        self::assertSame(0, $label->version());
    }

    #[Test]
    public function the_first_place_is_0_and_a_place_cannot_be_negative(): void
    {
        self::assertSame(0, Label::create(LabelId::fromString(self::LABEL), UserId::fromString(self::USER), new LabelName('Flowing'), 0)->sortOrder());

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A label has a place of 0 or more, got -1.');

        Label::create(LabelId::fromString(self::LABEL), UserId::fromString(self::USER), new LabelName('Flowing'), -1);
    }

    #[Test]
    public function link_twice_links_once(): void
    {
        $label = self::label();

        $label->link(PlaylistId::fromString(self::P1));
        $label->link(PlaylistId::fromString(self::P1));
        $label->link(PlaylistId::fromString(self::P2));

        self::assertSame([self::P1, self::P2], array_map(static fn (PlaylistId $id): string => $id->toString(), $label->playlists()));
    }

    #[Test]
    public function unlink_removes_only_that_playlist(): void
    {
        $label = self::label();
        $label->link(PlaylistId::fromString(self::P1));
        $label->link(PlaylistId::fromString(self::P2));

        $label->unlink(PlaylistId::fromString(self::P1));

        self::assertSame([self::P2], array_map(static fn (PlaylistId $id): string => $id->toString(), $label->playlists()));
    }

    #[Test]
    public function unlink_of_an_unlinked_playlist_is_a_no_op(): void
    {
        $label = self::label();
        $label->link(PlaylistId::fromString(self::P2));

        $label->unlink(PlaylistId::fromString(self::P1));
        $label->unlink(PlaylistId::fromString(self::P1));

        self::assertCount(1, $label->playlists());
    }

    #[Test]
    public function name_is_trimmed_and_limited_to_40(): void
    {
        self::assertSame('Flowing', new LabelName("  Flowing \t")->value);
        self::assertSame(40, mb_strlen(new LabelName(str_repeat('é', 40))->value));
    }

    /** @return iterable<string, array{string}> */
    public static function badNames(): iterable
    {
        yield 'empty' => [''];
        yield 'only spaces' => ['   '];
        yield '41 characters' => [str_repeat('é', 41)];
        yield '41 characters after trimming' => [' '.str_repeat('a', 41).' '];
    }

    #[Test]
    #[DataProvider('badNames')]
    public function a_name_of_none_or_more_than_40_characters_is_refused(string $name): void
    {
        $this->expectException(InvalidLabelName::class);
        $this->expectExceptionMessage('A label name has 1 to 40 characters.');

        new LabelName($name);
    }

    private static function label(): Label
    {
        return Label::create(LabelId::fromString(self::LABEL), UserId::fromString(self::USER), new LabelName('Flowing'), 2);
    }
}
