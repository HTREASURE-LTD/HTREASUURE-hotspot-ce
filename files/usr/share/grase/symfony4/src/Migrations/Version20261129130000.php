<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Site visits: which sites (DNS names) each logged-in voucher looked up, one row
 * per voucher, site and hour
 */
final class Version20261129130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add site_visit';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS site_visit (
                id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
                username VARCHAR(64) NOT NULL,
                mac VARCHAR(17) DEFAULT NULL,
                ip VARCHAR(15) NOT NULL,
                domain VARCHAR(253) NOT NULL,
                hour_start DATETIME NOT NULL,
                first_seen DATETIME NOT NULL,
                last_seen DATETIME NOT NULL,
                hits INT UNSIGNED NOT NULL DEFAULT 1,
                UNIQUE INDEX uniq_site_visit_hour (username, domain, hour_start),
                INDEX idx_site_visit_last_seen (last_seen),
                INDEX idx_site_visit_domain (domain),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS site_visit');
    }
}
