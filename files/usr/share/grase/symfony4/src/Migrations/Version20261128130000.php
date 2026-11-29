<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Speed limits per group (kbit/s). The admin writes them to radgroupreply as
 * WISPr-Bandwidth-Max-Down/Up (bit/s), which CoovaChilli enforces. Limits
 * already in radgroupreply (GRASE 3's ChilliSpot-Bandwidth-Max-*, in kbit/s,
 * or WISPr) are copied in.
 */
final class Version20261128130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add download/upload speed limits to groups';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );

        // IF NOT EXISTS: a first attempt that stopped later in this migration
        // (MariaDB commits ALTER TABLE at once) must not block a re-run
        $this->addSql('ALTER TABLE `groups` ADD COLUMN IF NOT EXISTS BandwidthDown INT DEFAULT NULL, ADD COLUMN IF NOT EXISTS BandwidthUp INT DEFAULT NULL');
        foreach (['Down', 'Up'] as $dir) {
            // GRASE 3 used ChilliSpot-Bandwidth-Max-* (kbit/s); WISPr-Bandwidth-Max-* is bit/s
            foreach (["ChilliSpot-Bandwidth-Max-$dir" => 1, "WISPr-Bandwidth-Max-$dir" => 1000] as $attribute => $divisor) {
                $this->addSql(sprintf(
                    // Compare as numbers: CAST(g.id AS CHAR) takes the connection's collation,
                    // which on MariaDB 10.11 (utf8mb4_general_ci) clashes with the table's
                    "UPDATE `groups` g JOIN radgroupreply r ON r.GroupName REGEXP '^[0-9]+$' AND CAST(r.GroupName AS UNSIGNED) = g.id AND r.Attribute = '%s'
                     SET g.Bandwidth%s = GREATEST(8, ROUND(CAST(r.Value AS UNSIGNED) / %d))
                     WHERE g.Bandwidth%s IS NULL AND r.Value REGEXP '^[0-9]+$' AND CAST(r.Value AS UNSIGNED) > 0",
                    $attribute,
                    $dir,
                    $divisor,
                    $dir
                ));
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `groups` DROP COLUMN IF EXISTS BandwidthDown, DROP COLUMN IF EXISTS BandwidthUp');
    }
}
