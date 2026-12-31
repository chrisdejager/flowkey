<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\FakeCatalog;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What the fake source says about one of its tracks, in the DJ's library or not: what the fake player names it. */
final class FakeCatalogTest extends TestCase
{
    #[Test]
    public function names_a_track_of_the_fake_source_as_the_source_does(): void
    {
        self::assertSame(['title' => 'Sunday Bells', 'artists' => ['Ama Lindqvist', 'Oro'], 'durationMs' => 305000], (self::catalog())('fake', 'bells'));
    }

    #[Test]
    public function knows_no_track_it_does_not_hold_nor_one_of_another_source(): void
    {
        self::assertNull((self::catalog())('fake', 'unknown'));
        self::assertNull((self::catalog())('spotify', 'bells'));
    }

    private static function catalog(): FakeCatalog
    {
        $store = new InMemoryFakeSourceStore();
        $store->save(new FakeSourceState([], [new FakeTrack('bells', 'Sunday Bells', ['Ama Lindqvist', 'Oro'], 305000, null, null, null, null)]));

        return new FakeCatalog($store);
    }
}
