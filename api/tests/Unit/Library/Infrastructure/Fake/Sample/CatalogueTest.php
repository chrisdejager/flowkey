<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake\Sample;

use App\Library\Infrastructure\Fake\Sample\Catalogue;
use App\Library\Infrastructure\Fake\Sample\Dice;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CatalogueTest extends TestCase
{
    /** About one seed in three makes a name twice, so of twenty seeds some do. */
    #[Test]
    public function no_two_artists_share_a_name(): void
    {
        for ($seed = 1; $seed <= 20; ++$seed) {
            $catalogue = new Catalogue(new Dice($seed));
            $byName = [];
            for ($draw = 0; $draw < 2000; ++$draw) {
                $artist = $catalogue->artist();
                self::assertSame($byName[strtolower($artist->name)] ??= $artist, $artist, $artist->name);
            }
        }
    }
}
