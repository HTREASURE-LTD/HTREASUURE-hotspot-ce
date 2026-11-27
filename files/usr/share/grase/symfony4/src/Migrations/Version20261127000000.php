<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Convert audit_log.context and audit_log.extra from the removed Doctrine
 * "array" type (PHP serialize) to JSON.
 *
 * Existing rows are decoded with unserialize(..., ['allowed_classes' => false])
 * so no objects can be instantiated from stored data.
 */
final class Version20261127000000 extends AbstractMigration
{
    private const BATCH = 1000;

    public function getDescription(): string
    {
        return 'Convert audit_log context/extra from serialized PHP arrays to JSON';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform),
            'Migration can only be executed safely on MySQL/MariaDB.'
        );

        $lastId = 0;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, context, extra FROM audit_log WHERE id > ? ORDER BY id LIMIT ' . self::BATCH,
                [$lastId]
            );
            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $this->connection->update('audit_log', [
                    'context' => self::toJson($row['context']),
                    'extra'   => self::toJson($row['extra']),
                ], ['id' => $row['id']]);
            }
        } while (count($rows) === self::BATCH);

        $this->addSql('ALTER TABLE audit_log CHANGE context context JSON NOT NULL, CHANGE extra extra JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE audit_log CHANGE context context LONGTEXT NOT NULL COMMENT '(DC2Type:array)', CHANGE extra extra LONGTEXT NOT NULL COMMENT '(DC2Type:array)'");
        $this->addSql('UPDATE audit_log SET context = \'a:0:{}\', extra = \'a:0:{}\'');
        $this->warnIf(true, 'Downgrade discards audit_log context/extra detail.');
    }

    private static function toJson(?string $value): string
    {
        if ($value === null || $value === '') {
            return '[]';
        }
        if (json_decode($value) !== null && json_last_error() === JSON_ERROR_NONE) {
            return $value; // already JSON
        }
        $decoded = @unserialize($value, ['allowed_classes' => false]);
        if (!is_array($decoded)) {
            $decoded = ['legacy' => $value];
        }

        return json_encode($decoded, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '[]';
    }
}
