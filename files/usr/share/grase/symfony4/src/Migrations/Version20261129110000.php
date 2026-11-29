<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * "Remember this device": which voucher a device (MAC) logs in with automatically
 */
final class Version20261129110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add remembered_device';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS remembered_device (
                mac CHAR(17) NOT NULL,
                username VARCHAR(64) NOT NULL,
                created_at DATETIME NOT NULL,
                last_used_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                INDEX idx_remembered_device_username (username),
                PRIMARY KEY(mac)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS remembered_device');
    }
}
