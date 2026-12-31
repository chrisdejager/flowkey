<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When the DJ last logged out: part of the remember-me signature (config/packages/security.yaml), so logging out makes
 * every remember-me cookie of the DJ's worthless, also one copied before.
 */
final class Version20261215000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'app_user.logged_out_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD logged_out_at timestamptz');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP logged_out_at');
    }
}
