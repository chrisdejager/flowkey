<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeSourceStateTest extends TestCase
{
    #[Test]
    public function to_array_and_back_gives_the_same_state(): void
    {
        $state = new FakeSourceState([
            new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', ['t1', 't2', 't1']),
            new FakePlaylist('afterglow', 'Afterglow', false, 's2', []),
        ]);

        self::assertSame(
            ['playlists' => [
                ['id' => 'flowing_2025', 'name' => 'Flowing 2025', 'editable' => true, 'snapshot' => 's1', 'tracks' => ['t1', 't2', 't1']],
                ['id' => 'afterglow', 'name' => 'Afterglow', 'editable' => false, 'snapshot' => 's2', 'tracks' => []],
            ]],
            $state->toArray(),
        );
        self::assertEquals($state, FakeSourceState::fromArray($state->toArray()));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function corrupt(): iterable
    {
        $playlist = ['id' => 'a', 'name' => 'A', 'editable' => true, 'snapshot' => 's', 'tracks' => []];

        yield 'not an object' => ['nonsense', 'playlists is missing'];
        yield 'no playlists' => [[], 'playlists is missing'];
        yield 'playlists not a list' => [['playlists' => ['a' => $playlist]], 'playlists is not a list'];
        yield 'playlists a string' => [['playlists' => 'a'], 'playlists is not a list'];
        yield 'playlist not an object' => [['playlists' => ['a']], 'id is missing'];
        yield 'name missing' => [['playlists' => [array_diff_key($playlist, ['name' => 0])]], 'name is missing'];
        yield 'id not a string' => [['playlists' => [['id' => 1] + $playlist]], 'id is not a string'];
        yield 'editable not a boolean' => [['playlists' => [['editable' => 'true'] + $playlist]], 'editable is not a boolean'];
        yield 'tracks not a list' => [['playlists' => [['tracks' => ['x' => 't1']] + $playlist]], 'tracks is not a list'];
        yield 'tracks a string' => [['playlists' => [['tracks' => 't1'] + $playlist]], 'tracks is not a list'];
        yield 'track not a string' => [['playlists' => [['tracks' => ['t1', 2]] + $playlist]], 'tracks holds a non-string'];
    }

    #[Test]
    #[DataProvider('corrupt')]
    public function anything_of_another_shape_is_refused_with_the_reason(mixed $data, string $reason): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage(\sprintf('The fake source state is corrupt (%s): run make fixtures.', $reason));

        FakeSourceState::fromArray($data);
    }

    #[Test]
    public function a_null_field_is_present_but_of_the_wrong_type(): void
    {
        $this->expectExceptionMessage('(snapshot is not a string)');

        FakeSourceState::fromArray(['playlists' => [['id' => 'a', 'name' => 'A', 'editable' => true, 'snapshot' => null, 'tracks' => []]]]);
    }
}
