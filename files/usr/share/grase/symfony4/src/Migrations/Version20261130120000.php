<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Two-step login for staff: the authenticator secret (encrypted), the last
 * code step used (no code works twice) and hashed recovery codes
 */
final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add staff_two_step';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS staff_two_step (
                username VARCHAR(50) NOT NULL,
                secret VARCHAR(255) NOT NULL,
                last_step BIGINT DEFAULT NULL,
                recovery_codes TEXT NOT NULL,
                enabled_at DATETIME NOT NULL,
                PRIMARY KEY(username)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS staff_two_step');
    }
}
