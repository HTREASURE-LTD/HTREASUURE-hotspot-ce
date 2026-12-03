<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Agents: staff accounts (shops, kiosks) that sell vouchers from a prepaid
 * balance, with a commission on each sale
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add agent and agent_ledger tables';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql('CREATE TABLE IF NOT EXISTS agent (
            username VARCHAR(50) NOT NULL,
            commission_bp INT UNSIGNED NOT NULL DEFAULT 0,
            phone VARCHAR(32) DEFAULT NULL,
            note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (username)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('CREATE TABLE IF NOT EXISTS agent_ledger (
            id INT UNSIGNED AUTO_INCREMENT NOT NULL,
            username VARCHAR(50) NOT NULL,
            kind VARCHAR(12) NOT NULL,
            amount_kobo BIGINT NOT NULL,
            retail_kobo BIGINT UNSIGNED NOT NULL DEFAULT 0,
            commission_kobo BIGINT UNSIGNED NOT NULL DEFAULT 0,
            vouchers INT UNSIGNED NOT NULL DEFAULT 0,
            batch_id INT DEFAULT NULL,
            note VARCHAR(255) DEFAULT NULL,
            created_by VARCHAR(50) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY agent_ledger_user (username, created_at)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS agent_ledger');
        $this->addSql('DROP TABLE IF EXISTS agent');
    }
}
