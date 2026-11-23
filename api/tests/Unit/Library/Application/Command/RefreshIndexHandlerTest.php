<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Command;

use App\Library\Application\Command\RefreshIndex;
use App\Library\Application\Command\RefreshIndexHandler;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Library\Infrastructure\SeededCurrentUser;
use App\Tests\Unit\Library\InMemoryPlaylistRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class RefreshIndexHandlerTest extends TestCase
{
    #[Test]
    public function syncs_the_playlists_of_the_current_user(): void
    {
        $source = new InMemoryFakeSourceStore();
        $source->save(new FakeSourceState([new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', ['t1'])]));
        $index = new InMemoryPlaylistRepository();
        $handler = new RefreshIndexHandler(new SeededCurrentUser(), new PlaylistIndexSync(new FakeMusicSource($source, new NullLogger()), $index));

        $handler(new RefreshIndex());

        self::assertCount(1, $index->all());
        self::assertSame(SeededCurrentUser::ID, $index->all()[0]->userId()->toString());
    }
}
