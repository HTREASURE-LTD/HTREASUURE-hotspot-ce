<?php

namespace App\Entity\Radius;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Class GroupManager
 */
class GroupManager
{
    /**
     * Holds the Doctrine entity manager for database interaction
     *
     * @var EntityManager
     */
    protected $em;

    /**
     * Holds the Symfony2 event dispatcher service
     *
     * @var EventDispatcherInterface
     */
    protected $dispatcher;

    /**
     * Entity-specific repo, useful for finding entities, for example
     *
     * @var EntityRepository
     */
    protected $repo;

    /**
     * GroupManager constructor.
     *
     * @param EventDispatcherInterface $dispatcher
     * @param EntityManagerInterface   $em
     */
    public function __construct(EventDispatcherInterface $dispatcher, EntityManagerInterface $em)
    {
        $this->dispatcher = $dispatcher;
        $this->em = $em;
        $this->repo = $em->getRepository(Group::class);
    }

    /**
     * @return Group
     */
    public function createGroup()
    {
        return new Group();
    }

    /**
     * @param \App\Entity\Radius\Group $group
     *
     * @throws \Doctrine\ORM\ORMException
     * @throws \Doctrine\ORM\OptimisticLockException
     */
    public function saveGroup(Group $group)
    {
        $this->em->persist($group);
        $this->em->flush();
        $this->syncRadiusReply($group);
        // And then we can dispatch an event if we desire
        //$this->dispatcher->dispatch('grase.group.save', new GroupEvent($group));
    }

    public const ATTR_DOWN = 'WISPr-Bandwidth-Max-Down';
    public const ATTR_UP = 'WISPr-Bandwidth-Max-Up';
    /** Check item: FreeRADIUS refuses a login when this many other devices are online */
    public const ATTR_DEVICES = 'Simultaneous-Use';
    /** GRASE 3's attributes (kbit/s): replaced on save so the NAS never gets two limits */
    private const LEGACY_ATTRS = ['ChilliSpot-Bandwidth-Max-Down', 'ChilliSpot-Bandwidth-Max-Up'];

    /**
     * Write the group's speed limits to radgroupreply and its device limit to
     * radgroupcheck (GroupName is the group id, as in radusergroup). They apply
     * from the next login.
     */
    public function syncRadiusReply(Group $group): void
    {
        $db = $this->em->getConnection();
        $groupName = (string) $group->getId();
        $db->transactional(static function ($db) use ($group, $groupName): void {
            $db->executeStatement(
                'DELETE FROM radgroupreply WHERE GroupName = ? AND Attribute IN (?, ?, ?, ?)',
                [$groupName, self::ATTR_DOWN, self::ATTR_UP, ...self::LEGACY_ATTRS]
            );
            foreach ([self::ATTR_DOWN => $group->getBandwidthDown(), self::ATTR_UP => $group->getBandwidthUp()] as $attribute => $kbps) {
                if ($kbps) {
                    $db->insert('radgroupreply', [
                        'GroupName' => $groupName,
                        'Attribute' => $attribute,
                        'op'        => ':=',
                        'Value'     => (string) ($kbps * 1000), // WISPr values are bit/s
                    ]);
                }
            }
            // Opening hours apply to every group, new ones included
            $db->executeStatement('DELETE FROM radgroupcheck WHERE GroupName = ? AND Attribute = ?', [$groupName, \App\Util\OpeningHours::ATTR]);
            $hoursRaw = $db->fetchOne('SELECT value FROM settings WHERE setting = ?', [\App\Entity\Setting::OPENING_HOURS]);
            $rule = \App\Util\OpeningHours::loginTime(\App\Util\OpeningHours::normalise(false === $hoursRaw ? null : json_decode((string) $hoursRaw, true)));
            if (null !== $rule) {
                $db->insert('radgroupcheck', ['GroupName' => $groupName, 'Attribute' => \App\Util\OpeningHours::ATTR, 'op' => ':=', 'Value' => $rule]);
            }
            $db->executeStatement('DELETE FROM radgroupcheck WHERE GroupName = ? AND Attribute = ?', [$groupName, self::ATTR_DEVICES]);
            if ($group->getMaxDevices()) {
                $db->insert('radgroupcheck', [
                    'GroupName' => $groupName,
                    'Attribute' => self::ATTR_DEVICES,
                    'op'        => ':=',
                    'Value'     => (string) $group->getMaxDevices(),
                ]);
            }
        });
    }
}
