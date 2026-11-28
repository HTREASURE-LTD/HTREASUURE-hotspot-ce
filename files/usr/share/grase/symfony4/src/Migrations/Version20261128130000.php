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

        $this->addSql('ALTER TABLE `groups` ADD BandwidthDown INT DEFAULT NULL, ADD BandwidthUp INT DEFAULT NULL');
        foreach (['Down', 'Up'] as $dir) {
            // GRASE 3 used ChilliSpot-Bandwidth-Max-* (kbit/s); WISPr-Bandwidth-Max-* is bit/s
            foreach (["ChilliSpot-Bandwidth-Max-$dir" => 1, "WISPr-Bandwidth-Max-$dir" => 1000] as $attribute => $divisor) {
                $this->addSql(sprintf(
                    "UPDATE `groups` g JOIN radgroupreply r ON r.GroupName = CAST(g.id AS CHAR) AND r.Attribute = '%s'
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
        $this->addSql('ALTER TABLE `groups` DROP BandwidthDown, DROP BandwidthUp');
    }
}
