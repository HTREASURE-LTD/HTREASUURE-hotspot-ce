<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add the IPv6 accounting columns that FreeRADIUS 3.0.x/3.2.x stock MySQL
 * accounting queries write (framedipv6address, framedipv6prefix,
 * framedinterfaceid, delegatedipv6prefix). Without them every accounting
 * Start/Interim/Stop insert from a current FreeRADIUS fails.
 */
final class Version20261127120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add FreeRADIUS 3.2 IPv6 accounting columns to radacct';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );

        foreach ([
            'FramedIPv6Address'   => 45,
            'FramedIPv6Prefix'    => 45,
            'FramedInterfaceId'   => 44,
            'DelegatedIPv6Prefix' => 45,
        ] as $column => $length) {
            $exists = $this->connection->fetchOne(
                'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['radacct', $column]
            );
            if (!$exists) {
                $this->addSql(sprintf(
                    "ALTER TABLE radacct ADD %s VARCHAR(%d) NOT NULL DEFAULT ''",
                    $column,
                    $length
                ));
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE radacct DROP COLUMN FramedIPv6Address, DROP COLUMN FramedIPv6Prefix, DROP COLUMN FramedInterfaceId, DROP COLUMN DelegatedIPv6Prefix');
    }
}
