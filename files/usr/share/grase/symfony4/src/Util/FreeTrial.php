<?php

namespace App\Util;

use App\Entity\Radius\Group;
use App\Entity\Radius\GroupManager;
use App\Entity\Setting;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Free daily trial: each device may use the hotspot free for a few minutes a day.
 *
 * Built on GRASE's free login (AutoCreateUser: one account per device MAC, in the
 * group named by Setting::AUTO_CREATE_GROUP, logged in without the customer seeing
 * a password). This keeps a "Free trial" group for it, with FreeRADIUS's
 * Max-Daily-Session (sqlcounter time_daily, reset at midnight) and speed limits.
 */
class FreeTrial
{
    public const GROUP_NAME = 'Free trial';
    public const ATTR_DAILY = 'Max-Daily-Session';
    public const DEFAULT_MINUTES = 15;

    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly GroupManager $groups,
        private readonly Connection $db,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    private function group(): ?Group
    {
        return $this->em->getRepository(Group::class)->findOneBy(['name' => self::GROUP_NAME]);
    }

    public function isEnabled(): bool
    {
        return self::GROUP_NAME === $this->settings->getSettingValue(Setting::AUTO_CREATE_GROUP);
    }

    /**
     * Minutes per device per day while the trial is on
     */
    public function minutes(): int
    {
        $minutes = (int) $this->settings->getSettingValue(Setting::FREE_TRIAL_MINUTES);

        return $minutes >= 1 && $minutes <= 240 ? $minutes : self::DEFAULT_MINUTES;
    }

    /**
     * @return array{enabled: bool, minutes: int, down: ?int, up: ?int, other_group: ?string}
     */
    public function status(): array
    {
        $group = $this->group();
        $current = (string) $this->settings->getSettingValue(Setting::AUTO_CREATE_GROUP);

        return [
            'enabled'     => $this->isEnabled(),
            'minutes'     => $this->minutes(),
            'down'        => $group?->getBandwidthDown(),
            'up'          => $group?->getBandwidthUp(),
            // GRASE's free login already pointed at another group (set up by hand)
            'other_group' => '' !== $current && self::GROUP_NAME !== $current ? $current : null,
        ];
    }

    public function save(bool $enabled, int $minutes, ?int $down, ?int $up, ?string $by = null): void
    {
        $minutes = max(1, min(240, $minutes));
        $group = $this->group() ?? $this->groups->createGroup();
        $group->setName(self::GROUP_NAME);
        $group->setComment('Free daily trial (Settings > Free trial). Do not rename.');
        // No lifetime limits: the daily allowance is the limit
        $group->setMaxSeconds(null);
        $group->setMaxOctets(null);
        $group->setBandwidthDown($down);
        $group->setBandwidthUp($up);
        $this->groups->saveGroup($group);

        $groupName = (string) $group->getId();
        $this->db->transactional(function (Connection $db) use ($groupName, $minutes): void {
            $db->executeStatement('DELETE FROM radgroupcheck WHERE GroupName = ? AND Attribute = ?', [$groupName, self::ATTR_DAILY]);
            $db->insert('radgroupcheck', ['GroupName' => $groupName, 'Attribute' => self::ATTR_DAILY, 'op' => ':=', 'Value' => (string) ($minutes * 60)]);
        });

        $this->settings->setSettingValue(Setting::FREE_TRIAL_MINUTES, $minutes);
        if ($enabled) {
            $this->settings->setSettingValue(Setting::AUTO_CREATE_GROUP, self::GROUP_NAME);
            if ('' === (string) $this->settings->getSettingValue(Setting::AUTO_CREATE_PASSWORD)) {
                // Never shown to anyone: the gateway answers the login challenge with it
                $this->settings->setSettingValue(Setting::AUTO_CREATE_PASSWORD, bin2hex(random_bytes(12)));
            }
        } elseif ($this->isEnabled()) {
            $this->settings->setSettingValue(Setting::AUTO_CREATE_GROUP, '');
        }
        $this->em->flush();
        $this->auditLogger->info('free_trial.saved_audit', ['enabled' => $enabled ? 'on' : 'off', 'minutes' => $minutes, 'by' => (string) $by]);
    }

    /**
     * Devices that used the free trial today
     */
    public function devicesToday(): int
    {
        $group = $this->group();
        if (null === $group) {
            return 0;
        }

        return (int) $this->db->fetchOne(
            'SELECT COUNT(DISTINCT a.UserName) FROM radacct a JOIN radusergroup g ON g.UserName = a.UserName
             WHERE g.GroupName = ? AND a.AcctStartTime >= CURDATE()',
            [(string) $group->getId()]
        );
    }
}
