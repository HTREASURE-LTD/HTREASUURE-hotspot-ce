<?php

namespace App\Menu;

use App\Entity\Radius\Group;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Builds the main sidebar menu for navigating the hotspot admin.
 */
class MainMenu
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ?AuthorizationCheckerInterface $authorization = null,
    ) {
    }

    public function createMenu(): MenuItem
    {
        $menu = new MenuItem('sidebar_menu', '');

        $menu->addChild(new MenuItem('nav_config_dashboard', 'grase.menu.dashboard', 1))
            ->setRole('ROLE_USER')
            ->setRoute('grase_radmin_homepage')
            ->setIcon('dashboard');

        $menu->addChild(new MenuItem('nav_header_accounts', 'grase.menu.accounts.header', 5))
            ->setHeader();

        $usersMenu = $menu->addChild(new MenuItem('nav_config_users', 'grase.menu.users', 5))
            ->setRole('ROLE_SUPERADMIN')
            ->setLink('#')
            ->setCollapsible()
            ->setIcon('group');
        $usersMenu->addChild(new MenuItem('nav_config_users-all', 'grase.menu.users.allusers'))
            ->setRoute('grase_users')
            ->setIcon('group');
        $this->buildUserGroupsItems($usersMenu);

        $menu->addChild(new MenuItem('nav_vouchers', 'vouchers.menu', 5))
            ->setRole('ROLE_CASHIER')
            ->setRoute('grase_vouchers')
            ->setIcon('confirmation_number');

        $menu->addChild(new MenuItem('nav_agents', 'agents.menu', 5))
            ->setRole('ROLE_ADMIN')
            ->setRoute('grase_agents')
            ->setIcon('storefront');

        $menu->addChild(new MenuItem('nav_payments', 'payments.menu', 5))
            ->setRole('ROLE_ADMIN')
            ->setRoute('grase_payments')
            ->setIcon('payments');

        $menu->addChild(new MenuItem('nav_create_user', 'grase.menu.users.new', 6))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_user_new')
            ->setIcon('person_add');

        $menu->addChild(new MenuItem('nav_config_groups', 'grase.menu.groups', 10))
            ->setRole('ROLE_ADMIN')
            ->setRoute('grase_groups')
            ->setIcon('groups');

        $menu->addChild(new MenuItem('nav_create_group', 'grase.menu.groups.new', 11))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_group_new')
            ->setIcon('group_add');

        $menu->addChild(new MenuItem('nav_header_sessions', 'grase.menu.sessions.header', 15))
            ->setHeader();

        $menu->addChild(new MenuItem('nav_session_active_sessions', 'grase.menu.sessions.active', 16))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_session')
            ->setIcon('compare_arrows');

        $menu->addChild(new MenuItem('nav_reports', 'reports.menu', 16))
            ->setRole('ROLE_ADMIN')
            ->setRoute('grase_reports')
            ->setIcon('bar_chart');

        $menu->addChild(new MenuItem('nav_feedback', 'feedback.menu', 16))
            ->setRole('ROLE_ADMIN')
            ->setRoute('grase_feedback')
            ->setIcon('reviews');

        $menu->addChild(new MenuItem('nav_site_visits', 'site_visits.menu', 16))
            ->setRole('ROLE_ADMIN')
            ->setRoute('grase_site_visits')
            ->setIcon('travel_explore');

        $menu->addChild(new MenuItem('nav_report_dhcp_leases', 'grase.menu.dhcp_leases', 16))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_dhcp_leases')
            ->setIcon('dns');

        $menu->addChild(new MenuItem('nav_header_settings', 'grase.menu.settings.header', 30))
            ->setHeader();

        $settings = $menu->addChild(new MenuItem('nav_config_settings', 'admin.menu.settings', 30))
            ->setRole('ROLE_SUPERADMIN')
            ->setLink('#')
            ->setCollapsible()
            ->setIcon('settings');
        $settings->addChild(new MenuItem('nav_config_network_settings', 'grase.menu.settings.network', 1))
            ->setRoute('grase_settings_network')
            ->setIcon('settings_ethernet');
        $settings->addChild(new MenuItem('nav_config_announcement', 'announcement.menu', 1))
            ->setRoute('grase_announcement')
            ->setIcon('campaign');
        $settings->addChild(new MenuItem('nav_config_portal_settings', 'grase.menu.settings.portal', 1))
            ->setRoute('grase_settings_portal')
            ->setIcon('palette');
        $settings->addChild(new MenuItem('nav_config_payment_settings', 'grase.menu.settings.payments', 1))
            ->setRoute('grase_settings_payments')
            ->setIcon('credit_card');
        $settings->addChild(new MenuItem('nav_config_walled_garden', 'walled_garden.menu', 1))
            ->setRoute('grase_walled_garden')
            ->setIcon('public');
        $settings->addChild(new MenuItem('nav_config_blocked_sites', 'blocked_sites.menu', 1))
            ->setRoute('grase_blocked_sites')
            ->setIcon('block');
        $settings->addChild(new MenuItem('nav_config_opening_hours', 'opening_hours.menu', 1))
            ->setRoute('grase_opening_hours')
            ->setIcon('schedule');
        $settings->addChild(new MenuItem('nav_config_free_trial', 'free_trial.menu', 1))
            ->setRoute('grase_free_trial')
            ->setIcon('redeem');
        $settings->addChild(new MenuItem('nav_config_sms', 'sms.menu', 1))
            ->setRoute('grase_settings_sms')
            ->setIcon('sms');
        $settings->addChild(new MenuItem('nav_config_daily_email', 'daily_email.menu', 1))
            ->setRoute('grase_daily_email')
            ->setIcon('mail');
        $settings->addChild(new MenuItem('nav_config_alerts', 'alerts.menu', 1))
            ->setRoute('grase_alerts')
            ->setIcon('notifications');
        $settings->addChild(new MenuItem('nav_config_fair_use', 'fair_use.menu', 1))
            ->setRoute('grase_fair_use')
            ->setIcon('speed');
        $settings->addChild(new MenuItem('nav_config_advanced_settings', 'grase.menu.settings.advanced', 1))
            ->setRoute('grase_settings_advanced')
            ->setIcon('settings');

        $menu->addChild(new MenuItem('nav_header_admin', 'grase.menu.admin.header', 40))
            ->setHeader();

        $menu->addChild(new MenuItem('nav_admin_auditlog', 'grase.menu.admin.auditlog', 40))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_auditlog')
            ->setIcon('security');

        $menu->addChild(new MenuItem('nav_admin_staff', 'staff.menu', 40))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_staff')
            ->setIcon('badge');

        $menu->addChild(new MenuItem('nav_admin_backups', 'backups.menu', 40))
            ->setRole('ROLE_SUPERADMIN')
            ->setRoute('grase_backups')
            ->setIcon('backup');

        $menu->addChild(new MenuItem('nav_logout', 'grase.menu.logout', 100))
            ->setRoute('_grase_logout')
            ->setIcon('exit_to_app');

        // Only show what the logged-in account may open
        if (null !== $this->authorization) {
            $menu->filterChildren(fn (MenuItem $item) => null === $item->getRole() || $this->authorization->isGranted($item->getRole()));
            $menu->removeEmptyHeaders();
        }

        return $menu;
    }

    /**
     * Add a menu item for each group that has users, to list users in that group.
     */
    private function buildUserGroupsItems(MenuItem $usersMenu): void
    {
        $groups = $this->entityManager->getRepository(Group::class)->findBy([], ['name' => 'ASC']);
        /** @var Group $group */
        foreach ($groups as $group) {
            if (!$group->getUsergroups()->isEmpty()) {
                // Group names are user data: never translated, always escaped by Twig.
                $usersMenu->addChild(new MenuItem('nav_config_users_' . $group->getId(), $group->getName()))
                    ->setRoute('grase_users', ['group' => $group->getName()])
                    ->setIcon('group')
                    ->setTranslate(false);
            }
        }
    }
}
