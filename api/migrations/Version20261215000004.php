<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The DJ's source account keeps its tokens, sealed by TokenCipher (key id, nonce, ciphertext), never plain.
 *
 * The accounts made before this migration hold no tokens, and SQL cannot seal any for them. Only accounts of the fake
 * source can exist by then (main runs no phase 2 migration before this one), so they go: the next fake login opens a
 * new account. Their users stay, as any user does after a logout.
 */
final class Version20261215000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'source_account tokens, sealed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE FROM source_account WHERE source = 'fake'");
        $this->addSql(<<<'SQL'
            ALTER TABLE source_account
                ADD access_token bytea NOT NULL,
                ADD refresh_token bytea NOT NULL,
                ADD access_token_expires_at timestamptz NOT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source_account DROP access_token, DROP refresh_token, DROP access_token_expires_at');
    }
}
