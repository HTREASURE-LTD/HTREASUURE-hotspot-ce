<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Voucher by SMS: the customer's phone number on a payment and whether the SMS went
 */
final class Version20261201100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add payment.phone, sms_status, sms_message';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql('ALTER TABLE payment ADD COLUMN IF NOT EXISTS phone VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE payment ADD COLUMN IF NOT EXISTS sms_status VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE payment ADD COLUMN IF NOT EXISTS sms_message VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment DROP COLUMN IF EXISTS sms_message');
        $this->addSql('ALTER TABLE payment DROP COLUMN IF EXISTS sms_status');
        $this->addSql('ALTER TABLE payment DROP COLUMN IF EXISTS phone');
    }
}
