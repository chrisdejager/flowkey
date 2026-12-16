<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Spotify\SpotifyJson;
use App\Spotify\UnexpectedSpotifyAnswer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SpotifyJsonTest extends TestCase
{
    private const array JSON = ['text' => 'a', 'empty' => '', 'number' => 3, 'yes' => true, 'none' => null,
        'object' => ['k' => 'v'], 'emptyObject' => [], 'list' => [['k' => 1], ['k' => 2]], 'strings' => ['a', 'b'], 'numbers' => [1]];

    #[Test]
    public function an_object_is_decoded(): void
    {
        self::assertSame(['id' => 'x', 'n' => [1]], SpotifyJson::decode('{"id": "x", "n": [1]}'));
    }

    /** @return iterable<string, array{string}> */
    public static function notAnObject(): iterable
    {
        yield 'not json' => ['<html>'];
        yield 'a list' => ['[1, 2]'];
        yield 'a text' => ['"x"'];
    }

    #[Test]
    #[DataProvider('notAnObject')]
    public function anything_but_an_object_is_unexpected(string $body): void
    {
        $this->expectException(UnexpectedSpotifyAnswer::class);

        SpotifyJson::decode($body);
    }

    #[Test]
    public function an_empty_object_is_an_object(): void
    {
        self::assertSame([], SpotifyJson::decode('{}'));
    }

    #[Test]
    public function fields_are_read_by_type(): void
    {
        self::assertSame('a', SpotifyJson::string(self::JSON, 'text'));
        self::assertSame('a', SpotifyJson::optionalString(self::JSON, 'text'));
        self::assertNull(SpotifyJson::optionalString(self::JSON, 'empty'));
        self::assertNull(SpotifyJson::optionalString(self::JSON, 'none'));
        self::assertNull(SpotifyJson::optionalString(self::JSON, 'missing'));
        self::assertSame(3, SpotifyJson::int(self::JSON, 'number'));
        self::assertTrue(SpotifyJson::bool(self::JSON, 'yes'));
        self::assertFalse(SpotifyJson::bool(self::JSON, 'missing'));
        self::assertSame(['k' => 'v'], SpotifyJson::objectIn(self::JSON, 'object'));
        self::assertSame([], SpotifyJson::objectIn(self::JSON, 'emptyObject'));
        self::assertNull(SpotifyJson::optionalObjectIn(self::JSON, 'none'));
        self::assertSame([['k' => 1], ['k' => 2]], SpotifyJson::objectsIn(self::JSON, 'list'));
        self::assertSame([], SpotifyJson::objectsIn(['items' => []], 'items'));
        self::assertSame([['k' => 1]], SpotifyJson::objectsIn(['items' => [null, ['k' => 1], null]], 'items'), 'an empty entry is skipped');
        self::assertSame([null, ['k' => 1]], SpotifyJson::entriesIn(['items' => [null, ['k' => 1]]], 'items'), 'an empty entry is kept');
        self::assertSame('a', SpotifyJson::text(self::JSON, 'text'));
        self::assertSame('', SpotifyJson::text(self::JSON, 'empty'));
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function wrongTypes(): iterable
    {
        yield 'an empty text' => [static fn () => SpotifyJson::string(self::JSON, 'empty'), 'Spotify\'s field "empty" is not a text.'];
        yield 'a missing text' => [static fn () => SpotifyJson::string(self::JSON, 'missing'), 'Spotify\'s field "missing" is not a text.'];
        yield 'a number as a text' => [static fn () => SpotifyJson::optionalString(self::JSON, 'number'), 'Spotify\'s field "number" is not a text.'];
        yield 'a missing name' => [static fn () => SpotifyJson::text(self::JSON, 'missing'), 'Spotify\'s field "missing" is not a text.'];
        yield 'a number as a name' => [static fn () => SpotifyJson::text(self::JSON, 'number'), 'Spotify\'s field "number" is not a text.'];
        yield 'a text as a number' => [static fn () => SpotifyJson::int(self::JSON, 'text'), 'Spotify\'s field "text" is not a number.'];
        yield 'a text as true or false' => [static fn () => SpotifyJson::bool(self::JSON, 'text'), 'Spotify\'s field "text" is not true or false.'];
        yield 'a missing object' => [static fn () => SpotifyJson::objectIn(self::JSON, 'missing'), 'Spotify\'s field "missing" is not an object.'];
        yield 'a text as an object' => [static fn () => SpotifyJson::optionalObjectIn(self::JSON, 'text'), 'Spotify\'s field "text" is not an object.'];
        yield 'a list as an object' => [static fn () => SpotifyJson::optionalObjectIn(self::JSON, 'list'), 'Spotify\'s field "list" is not an object.'];
        yield 'an object as a list' => [static fn () => SpotifyJson::objectsIn(self::JSON, 'object'), 'Spotify\'s field "object" is not a list.'];
        yield 'a missing list' => [static fn () => SpotifyJson::objectsIn(self::JSON, 'missing'), 'Spotify\'s field "missing" is not a list.'];
        yield 'a list of texts' => [static fn () => SpotifyJson::objectsIn(self::JSON, 'strings'), 'Spotify\'s field "strings" is not a list of objects.'];
        yield 'entries that are texts' => [static fn () => SpotifyJson::entriesIn(self::JSON, 'strings'), 'Spotify\'s field "strings" is not a list of objects.'];
        yield 'entries that are no list' => [static fn () => SpotifyJson::entriesIn(self::JSON, 'object'), 'Spotify\'s field "object" is not a list.'];
    }

    /** @param \Closure(): mixed $read */
    #[Test]
    #[DataProvider('wrongTypes')]
    public function a_field_of_another_type_is_unexpected_and_named_without_its_value(\Closure $read, string $message): void
    {
        $this->expectException(UnexpectedSpotifyAnswer::class);
        $this->expectExceptionMessage($message);

        $read();
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function errorBodies(): iterable
    {
        yield 'a player error' => ['{"error":{"status":404,"message":"Player command failed: No active device found","reason":"NO_ACTIVE_DEVICE"}}', 'NO_ACTIVE_DEVICE'];
        yield 'an error without a reason' => ['{"error":{"status":403,"message":"Forbidden"}}', null];
        yield 'an empty reason' => ['{"error":{"status":403,"reason":""}}', null];
        yield 'a reason that is no text' => ['{"error":{"status":403,"reason":7}}', null];
        yield 'an error that is a text (the accounts service)' => ['{"error":"invalid_grant"}', null];
        yield 'no JSON' => ['<html>Bad gateway</html>', null];
        yield 'a JSON list' => ['[1]', null];
        yield 'nothing' => ['', null];
    }

    #[Test]
    #[DataProvider('errorBodies')]
    public function the_reason_of_an_error_is_read_when_there_is_one(string $body, ?string $reason): void
    {
        self::assertSame($reason, SpotifyJson::errorReason($body));
    }
}
