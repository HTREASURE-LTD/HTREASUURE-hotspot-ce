<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Blocked sites: domains the hotspot DNS answers with the gateway's "blocked" page
 */
final class Version20261130100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add blocked_site';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS blocked_site (
                domain VARCHAR(253) NOT NULL,
                category VARCHAR(32) DEFAULT NULL,
                created_at DATETIME NOT NULL,
                created_by VARCHAR(64) DEFAULT NULL,
                PRIMARY KEY(domain)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS blocked_site');
    }
}
