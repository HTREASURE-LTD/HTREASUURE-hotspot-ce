<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Paid access: plans customers can buy on the portal (price in kobo, a group
 * for the limits) and the payments made through Paystack or Flutterwave.
 */
final class Version20261128140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add payment_plan and payment (paid access through Paystack / Flutterwave)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS payment_plan (
                id INT UNSIGNED AUTO_INCREMENT NOT NULL,
                name VARCHAR(100) NOT NULL,
                description VARCHAR(255) DEFAULT NULL,
                price_kobo INT UNSIGNED NOT NULL,
                group_id INT NOT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS payment (
                id INT UNSIGNED AUTO_INCREMENT NOT NULL,
                reference VARCHAR(40) NOT NULL,
                provider VARCHAR(20) NOT NULL,
                plan_id INT UNSIGNED DEFAULT NULL,
                plan_name VARCHAR(100) NOT NULL,
                group_id INT NOT NULL,
                amount_kobo INT UNSIGNED NOT NULL,
                currency CHAR(3) NOT NULL DEFAULT 'NGN',
                email VARCHAR(255) NOT NULL,
                mac VARCHAR(17) DEFAULT NULL,
                client_ip VARCHAR(45) DEFAULT NULL,
                status VARCHAR(16) NOT NULL,
                provider_ref VARCHAR(100) DEFAULT NULL,
                message VARCHAR(255) DEFAULT NULL,
                username VARCHAR(64) DEFAULT NULL,
                created_at DATETIME NOT NULL,
                paid_at DATETIME DEFAULT NULL,
                UNIQUE INDEX uniq_payment_reference (reference),
                INDEX idx_payment_status (status, created_at),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE payment_plan');
    }
}
