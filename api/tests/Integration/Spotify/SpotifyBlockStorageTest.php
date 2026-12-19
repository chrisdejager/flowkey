<?php

declare(strict_types=1);

namespace App\Tests\Integration\Spotify;

use App\Shared\Application\SourceBusy;
use App\Spotify\SpotifyBlock;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\Database;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** The block lives in the database (pool spotify.block_cache, table cache_items), so the php and worker containers share it. */
final class SpotifyBlockStorageTest extends DatabaseTestCase
{
    #[Test]
    public function a_block_is_kept_in_the_database_so_another_process_sees_it(): void
    {
        $this->block()->answered(self::rateLimited());
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM cache_items'));

        self::ensureKernelShutdown();
        self::bootKernel();

        $this->expectException(SourceBusy::class);
        $this->block()->check('GET /v1/me');
    }

    #[Test]
    public function the_tests_database_reset_ends_a_block(): void
    {
        $this->block()->answered(self::rateLimited());

        Database::empty($this->connection());

        $this->block()->check('GET /v1/me');
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM cache_items'));
    }

    private function block(): SpotifyBlock
    {
        $block = self::getContainer()->get(SpotifyBlock::class);
        self::assertInstanceOf(SpotifyBlock::class, $block);

        return $block;
    }

    private static function rateLimited(): ResponseInterface
    {
        return new MockHttpClient(new MockResponse('{}', ['http_code' => 429, 'response_headers' => ['retry-after' => '60']]))->request('GET', 'https://api.spotify.com/v1/me');
    }
}
