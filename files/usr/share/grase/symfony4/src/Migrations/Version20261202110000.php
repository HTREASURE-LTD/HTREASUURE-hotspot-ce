<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fair use: per-minute data samples of live sessions, and the sessions slowed
 */
final class Version20261202110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add fair_use_sample and fair_use_event tables';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql('CREATE TABLE IF NOT EXISTS fair_use_sample (
            session_id VARCHAR(64) NOT NULL,
            sampled_at DATETIME NOT NULL,
            bytes BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (session_id, sampled_at),
            KEY fair_use_sample_time (sampled_at)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('CREATE TABLE IF NOT EXISTS fair_use_event (
            id INT UNSIGNED AUTO_INCREMENT NOT NULL,
            username VARCHAR(64) NOT NULL,
            mac VARCHAR(17) DEFAULT NULL,
            ip VARCHAR(45) NOT NULL,
            session_id VARCHAR(64) NOT NULL,
            used_bytes BIGINT UNSIGNED NOT NULL,
            started_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            restored_at DATETIME DEFAULT NULL,
            restore_reason VARCHAR(16) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY fair_use_event_active (restored_at),
            KEY fair_use_event_started (started_at)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS fair_use_event');
        $this->addSql('DROP TABLE IF EXISTS fair_use_sample');
    }
}
