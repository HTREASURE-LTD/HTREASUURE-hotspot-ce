<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration to get the new audit_log tables
 */
final class Version20190823234949 extends AbstractMigration
{
    /**
     * @param Schema $schema
     *
     * @throws \Doctrine\DBAL\Exception
     * @throws \Doctrine\Migrations\Exception\AbortMigration
     */
    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform),
            'Migration can only be executed safely on \'mysql\'.'
        );

        $this->addSql(
            'CREATE TABLE audit_log (
                    id INT AUTO_INCREMENT NOT NULL,
                    message LONGTEXT NOT NULL,
                    username VARCHAR(64),
                    context LONGTEXT NOT NULL COMMENT \'(DC2Type:array)\',
                    level SMALLINT NOT NULL,
                    level_name VARCHAR(50) NOT NULL,
                    extra LONGTEXT NOT NULL COMMENT \'(DC2Type:array)\',
                    created_at DATETIME NOT NULL,
                    PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB'
        );
    }

    /**
     * @param Schema $schema
     *
     * After we've created the new tables, migrate the data in (with a limit)
     */
    public function postUp(Schema $schema): void
    {
        parent::postUp($schema);

        // Migrate the most recent adminlog rows to audit_log. Plain DBAL is used
        // (not the ORM) so this migration keeps working as entities evolve.
        // context/extra were Doctrine "array" columns at this point (PHP
        // serialize); Version20261127000000 converts them to JSON afterwards.
        $oldAdminLogs = $this->connection->fetchAllAssociative('
            SELECT * FROM (
                SELECT id, timestamp, username, ipaddress, action
                FROM adminlog
                WHERE action != "CRON"
                ORDER BY id
                DESC LIMIT 5000) AS ttable
            ORDER BY id');

        $this->write(sprintf('Migrating %d admin log entries', count($oldAdminLogs)));

        $this->connection->beginTransaction();
        foreach ($oldAdminLogs as $oldAdminLog) {
            $createdAt = ($oldAdminLog['timestamp'] && $oldAdminLog['timestamp'] !== '0000-00-00 00:00:00')
                ? $oldAdminLog['timestamp']
                : date('Y-m-d H:i:s');
            $username = ($oldAdminLog['username'] && $oldAdminLog['username'] !== 'Anon') ? $oldAdminLog['username'] : null;
            $this->connection->insert('audit_log', [
                'message'    => (string) $oldAdminLog['action'],
                'username'   => $username,
                'context'    => serialize([]),
                'level'      => 200, // Monolog INFO
                'level_name' => 'INFO',
                'extra'      => serialize(['ip' => $oldAdminLog['ipaddress']]),
                'created_at' => $createdAt,
            ]);
        }
        $this->connection->commit();
    }

    /**
     * @param Schema $schema
     *
     * @throws \Doctrine\DBAL\Exception
     * @throws \Doctrine\Migrations\Exception\AbortMigration
     */
    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform),
            'Migration can only be executed safely on \'mysql\'.'
        );

        $this->addSql('DROP TABLE audit_log');
    }
}
