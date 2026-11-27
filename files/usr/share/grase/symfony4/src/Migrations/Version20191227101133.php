<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Setting;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Move old networkoptions serialized option to individual options
 */
final class Version20191227101133 extends AbstractMigration
{

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings CHANGE setting setting VARCHAR(30) NOT NULL');
    }

    /**
     * Convert the legacy serialized "networkoptions" setting into individual JSON settings.
     */
    public function postUp(Schema $schema): void
    {
        $raw = $this->connection->fetchOne("SELECT value FROM settings WHERE setting = 'networkoptions'");
        if ($raw === false) {
            // Already converted
            return;
        }
        // Never instantiate objects from stored data
        $old = @unserialize((string) $raw, ['allowed_classes' => false]);
        if (!is_array($old)) {
            $this->write('Legacy networkoptions setting could not be decoded; skipping conversion');

            return;
        }

        $this->connection->beginTransaction();
        $this->setSetting(Setting::NETWORK_LAN_INTERFACE, $old['lanif'] ?? null);
        $this->setSetting(Setting::NETWORK_LAN_IP, $old['lanipaddress'] ?? null);
        $this->setSetting(Setting::NETWORK_LAN_MASK, $old['networkmask'] ?? null);
        $this->setSetting(Setting::NETWORK_WAN_INTERFACE, $old['wanif'] ?? null);
        $this->setSetting(Setting::NETWORK_DNS_SERVERS, (array) ($old['dnsservers'] ?? []));
        $this->setSetting(Setting::NETWORK_BOGUS_NX, (array) ($old['bogusnx'] ?? []));
        $this->setSetting(Setting::NETWORK_LAST_CHANGED, time());
        $this->connection->delete('settings', ['setting' => 'networkoptions']);
        $this->connection->commit();
    }

    /**
     * @throws \Doctrine\Migrations\Exception\AbortMigration
     */
    public function down(Schema $schema): void
    {
        $this->abortIf(
            !($this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform),
            'Migration can only be executed safely on \'mysql\'.'
        );

        $this->addSql('ALTER TABLE settings CHANGE setting setting VARCHAR(20) NOT NULL');
    }

    /**
     * Upsert a setting row; values are stored JSON-encoded (see App\Entity\Setting::setValue).
     */
    private function setSetting(string $name, mixed $value): void
    {
        $json = json_encode($value);
        $exists = $this->connection->fetchOne('SELECT 1 FROM settings WHERE setting = ?', [$name]);
        if ($exists) {
            $this->connection->update('settings', ['value' => $json], ['setting' => $name]);
        } else {
            $this->connection->insert('settings', ['setting' => $name, 'value' => $json]);
        }
    }
}
