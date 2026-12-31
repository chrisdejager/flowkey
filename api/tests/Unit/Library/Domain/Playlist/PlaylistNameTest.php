<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Playlist;

use App\Library\Domain\Playlist\InvalidPlaylistName;
use App\Library\Domain\Playlist\PlaylistName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlaylistNameTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'as typed' => ['Friday 9.1.2027', 'Friday 9.1.2027'];
        yield 'trimmed' => ["  Friday \n", 'Friday'];
        yield 'trimmed of a space that does not break' => ["\u{00A0}Friday\u{00A0}", 'Friday'];
        yield '1 character' => ['F', 'F'];
        yield '100 characters, not bytes' => [str_repeat('ä', 100), str_repeat('ä', 100)];
        yield '100 characters once trimmed' => [' '.str_repeat('a', 100).' ', str_repeat('a', 100)];
        yield 'an emoji of several code points' => ['👩‍🎤 set', '👩‍🎤 set'];
    }

    #[Test]
    #[DataProvider('names')]
    public function is_what_the_dj_typed_trimmed(string $typed, string $name): void
    {
        self::assertSame($name, new PlaylistName($typed)->value);
    }

    /** @return iterable<string, array{string}> */
    public static function noNames(): iterable
    {
        yield 'empty' => [''];
        yield 'only spaces' => [" \u{00A0} "];
        yield '101 characters' => [str_repeat('ä', 101)];
        yield 'two lines' => ["Friday\nSaturday"];
        yield 'a NUL, which the index cannot hold' => ["Fri\0day"];
    }

    #[Test]
    #[DataProvider('noNames')]
    public function refuses_what_is_no_name_without_repeating_it(string $typed): void
    {
        $this->expectException(InvalidPlaylistName::class);
        $this->expectExceptionMessage('A playlist name has 1 to 100 characters, on one line.');

        new PlaylistName($typed);
    }
}
