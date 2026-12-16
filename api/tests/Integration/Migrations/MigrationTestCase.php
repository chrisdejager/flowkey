<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Integration\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** A migration on data as it was before it: migrate down to the version before, write the old data, migrate up. */
abstract class MigrationTestCase extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $this->migrate('latest');
        parent::tearDown();
    }

    /** In a fresh kernel each time: Doctrine Migrations freezes a migration once it ran in a process. */
    protected function migrate(string $version): void
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        self::assertNotNull(self::$kernel);
        $migrate = new CommandTester(new Application(self::$kernel)->find('doctrine:migrations:migrate'));
        self::assertSame(0, $migrate->execute(['version' => $version, '--allow-no-migration' => true], ['interactive' => false]), $migrate->getDisplay());
    }
}
