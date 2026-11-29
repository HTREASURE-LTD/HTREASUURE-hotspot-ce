<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Devices per voucher: groups.MaxDevices, sent to FreeRADIUS as Simultaneous-Use
 */
final class Version20261130110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add groups.MaxDevices';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql('ALTER TABLE `groups` ADD COLUMN IF NOT EXISTS MaxDevices INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `groups` DROP COLUMN IF EXISTS MaxDevices');
    }
}
