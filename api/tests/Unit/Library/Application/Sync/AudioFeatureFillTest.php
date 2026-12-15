<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Sync;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Sync\AudioFeatureFill;
use App\Library\Application\Sync\AudioFeatureStore;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The batching itself is proven against the database in PlaylistIndexSyncTest. */
final class AudioFeatureFillTest extends TestCase
{
    #[Test]
    public function a_batch_holds_at_least_one_recording(): void
    {
        self::assertInstanceOf(AudioFeatureFill::class, new AudioFeatureFill(self::createStub(AudioFeatureProvider::class), self::createStub(AudioFeatureStore::class), 1));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A batch holds at least one recording, got 0.');

        new AudioFeatureFill(self::createStub(AudioFeatureProvider::class), self::createStub(AudioFeatureStore::class), 0);
    }

    #[Test]
    public function without_a_provider_it_looks_nothing_up_and_stores_nothing(): void
    {
        $store = $this->createMock(AudioFeatureStore::class);
        $store->expects(self::never())->method('missing');
        $store->expects(self::never())->method('save');

        self::assertSame(0, new AudioFeatureFill(null, $store, 50)->fillMissing(UserId::fromString('019ab0c0-1111-7000-8000-000000000001')));
    }
}
