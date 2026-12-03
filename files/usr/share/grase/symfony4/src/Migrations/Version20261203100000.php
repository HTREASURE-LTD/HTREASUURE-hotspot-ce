<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Promo codes for the portal's pay form, and the discount on each payment
 */
final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add promo_code table and payment.promo_code / discount_kobo';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );
        $this->addSql('CREATE TABLE IF NOT EXISTS promo_code (
            id INT UNSIGNED AUTO_INCREMENT NOT NULL,
            code VARCHAR(32) NOT NULL,
            kind VARCHAR(8) NOT NULL,
            value INT UNSIGNED NOT NULL,
            plan_id INT UNSIGNED DEFAULT NULL,
            starts_at DATETIME DEFAULT NULL,
            ends_at DATETIME DEFAULT NULL,
            max_uses INT UNSIGNED DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY promo_code_code (code)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('ALTER TABLE payment ADD COLUMN IF NOT EXISTS promo_code VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE payment ADD COLUMN IF NOT EXISTS discount_kobo INT UNSIGNED NOT NULL DEFAULT 0');
        $this->addSql('CREATE INDEX IF NOT EXISTS payment_promo_code ON payment (promo_code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS payment_promo_code ON payment');
        $this->addSql('ALTER TABLE payment DROP COLUMN IF EXISTS discount_kobo');
        $this->addSql('ALTER TABLE payment DROP COLUMN IF EXISTS promo_code');
        $this->addSql('DROP TABLE IF EXISTS promo_code');
    }
}
