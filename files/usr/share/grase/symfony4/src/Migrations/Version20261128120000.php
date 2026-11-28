<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Voucher batches: name, group and creator of each batch of vouchers. Members
 * stay in the GRASE 3 `batch` table (batchID, UserName), so batches from an
 * upgraded GRASE 3 install keep working; new IDs start above the old ones.
 */
final class Version20261128120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add voucher_batch (batch name, group, creator, date)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS voucher_batch (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(100) NOT NULL,
                group_name VARCHAR(255) DEFAULT NULL,
                created_at DATETIME NOT NULL,
                created_by VARCHAR(64) DEFAULT NULL,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Voucher batches; members are in batch (batchID, UserName)'
            SQL);

        $maxLegacy = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(batchID), 0) FROM batch');
        if ($maxLegacy > 0) {
            $this->addSql(sprintf('ALTER TABLE voucher_batch AUTO_INCREMENT = %d', $maxLegacy + 1));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS voucher_batch');
    }
}
