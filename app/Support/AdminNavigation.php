<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Lang;

class AdminNavigation
{
    /**
     * Build role- and department-scoped sidebar navigation groups (single source of truth
     * for desktop sidebar, mobile drawer, and dashboard section grouping).
     *
     * @return array{
     *     groups: list<array{
     *         key: string,
     *         label: string,
     *         default_open: bool,
     *         has_active: bool,
     *         labels: list<string>,
     *         items: list<array{route: string, active: string, label: string, icon: string, show: bool}>
     *     }>,
     *     initial_open_keys: list<string>
     * }
     */
    public static function sidebarGroupsFor(?User $user, ?string $mosqueId): array
    {
        $can = static fn (string $perm): bool => $user !== null && $user->hasPermission($perm, $mosqueId);
        $canContentArea = $can('content.view') || $can('content.draft') || $can('education.manage');

        $rawGroups = [
            [
                'key' => 'tv',
                'label' => __('masjid.nav.group_tv'),
                'default_open' => true,
                'items' => [
                    ['route' => 'admin.display.index', 'active' => 'admin.display.index', 'label' => __('masjid.nav.display_overview'), 'icon' => 'tv', 'show' => $can('display.view')],
                    ['route' => 'admin.display.preview', 'active' => 'admin.display.preview', 'label' => __('masjid.nav.display_preview'), 'icon' => 'eye', 'show' => $can('display.view')],
                    ['route' => 'admin.display.playlist.index', 'active' => 'admin.display.playlist.*', 'label' => __('masjid.nav.playlist'), 'icon' => 'list', 'show' => $can('display.manage')],
                    ['route' => 'admin.display.settings.edit', 'active' => 'admin.display.settings.*', 'label' => __('masjid.nav.display_settings'), 'icon' => 'sliders', 'show' => $can('display.manage')],
                    ['route' => 'admin.devices.index', 'active' => 'admin.devices.*', 'label' => __('masjid.nav.devices'), 'icon' => 'tv', 'show' => $can('device.view') || $can('device.manage')],
                ],
            ],
            [
                'key' => 'worship',
                'label' => __('masjid.nav.group_worship'),
                'default_open' => true,
                'items' => [
                    ['route' => 'admin.prayer.schedule.index', 'active' => 'admin.prayer.schedule.*', 'label' => __('masjid.nav.prayer_schedule'), 'icon' => 'clock', 'show' => $can('prayer.view')],
                    ['route' => 'admin.prayer.settings.edit', 'active' => 'admin.prayer.settings.*', 'label' => __('masjid.nav.prayer_settings'), 'icon' => 'sliders', 'show' => $can('prayer.manage')],
                    ['route' => 'admin.friday-schedules.index', 'active' => 'admin.friday-schedules.*', 'label' => __('masjid.nav.friday_schedules'), 'icon' => 'calendar', 'show' => $can('content.manage')],
                    ['route' => 'admin.kultum-schedules.index', 'active' => 'admin.kultum-schedules.*', 'label' => __('masjid.nav.kultum_schedules'), 'icon' => 'book', 'show' => $can('content.manage')],
                    ['route' => 'admin.phbi-events.index', 'active' => 'admin.phbi-events.*', 'label' => __('masjid.nav.phbi_events'), 'icon' => 'moon', 'show' => $can('content.manage')],
                ],
            ],
            [
                'key' => 'content',
                'label' => __('masjid.nav.group_content_media'),
                'default_open' => false,
                'items' => [
                    ['route' => 'admin.events.index', 'active' => 'admin.events.*', 'label' => __('masjid.nav.events'), 'icon' => 'calendar', 'show' => $can('content.view') || $can('content.draft') || $can('content.manage')],
                    ['route' => 'admin.announcements.index', 'active' => 'admin.announcements.*', 'label' => __('masjid.nav.announcements'), 'icon' => 'megaphone', 'show' => $can('content.view') || $can('content.draft') || $can('content.manage')],
                    ['route' => 'admin.education.index', 'active' => 'admin.education.*', 'label' => __('masjid.nav.education'), 'icon' => 'book', 'show' => $can('education.manage') || $can('content.view')],
                    ['route' => 'admin.media.index', 'active' => 'admin.media.*', 'label' => __('masjid.nav.media'), 'icon' => 'image', 'show' => $can('media.manage') && $canContentArea],
                ],
            ],
            [
                'key' => 'programs',
                'label' => __('masjid.nav.group_programs'),
                'default_open' => false,
                'items' => [
                    ['route' => 'admin.serambi-bookings.index', 'active' => 'admin.serambi-bookings.*', 'label' => __('masjid.nav.serambi_bookings'), 'icon' => 'building', 'show' => $can('content.manage')],
                    ['route' => 'admin.ramadan.index', 'active' => 'admin.ramadan.index', 'label' => __('masjid.nav.ramadan'), 'icon' => 'moon', 'show' => $can('program.view') || $can('program.manage')],
                    ['route' => 'admin.qurban.index', 'active' => 'admin.qurban.*', 'label' => __('masjid.nav.qurban'), 'icon' => 'heart', 'show' => $can('program.view') || $can('program.manage')],
                ],
            ],
            [
                'key' => 'finance',
                'label' => __('masjid.nav.group_finance_donation'),
                'default_open' => false,
                'items' => [
                    ['route' => 'admin.finance.entries.index', 'active' => 'admin.finance.entries.*', 'label' => __('masjid.nav.finance_entries'), 'icon' => 'receipt', 'show' => $can('finance.manage')],
                    ['route' => 'admin.finance.annual-summaries.index', 'active' => 'admin.finance.annual-summaries.*', 'label' => __('masjid.nav.finance_annual_summaries'), 'icon' => 'wallet', 'show' => $can('finance.manage')],
                    ['route' => 'admin.finance.reports.index', 'active' => 'admin.finance.reports.*', 'label' => __('masjid.nav.finance_reports'), 'icon' => 'receipt', 'show' => $can('finance.report') || $can('finance.view_aggregate')],
                    ['route' => 'admin.finance.accounts.index', 'active' => 'admin.finance.accounts.*', 'label' => __('masjid.nav.fund_accounts'), 'icon' => 'wallet', 'show' => $can('finance.manage')],
                    ['route' => 'admin.finance.donation-instructions.index', 'active' => 'admin.finance.donation-instructions.*', 'label' => __('masjid.nav.donation_instructions'), 'icon' => 'qr', 'show' => $can('donation.manage') || $can('donation.approve') || $can('finance.view_aggregate')],
                    ['route' => 'admin.ramadan.finance', 'active' => 'admin.ramadan.finance', 'label' => __('masjid.nav.ramadan_finance'), 'icon' => 'wallet', 'show' => $can('finance.report') || $can('finance.view_aggregate')],
                    ['route' => 'admin.media.index', 'active' => 'admin.media.*', 'label' => __('masjid.nav.finance_media'), 'icon' => 'image', 'show' => $can('media.manage') && ! $canContentArea],
                ],
            ],
            [
                'key' => 'system',
                'label' => __('masjid.nav.group_system'),
                'default_open' => false,
                'items' => [
                    ['route' => 'admin.mosque-profile.edit', 'active' => 'admin.mosque-profile.*', 'label' => __('masjid.nav.mosque_profile'), 'icon' => 'building', 'show' => $can('mosque.manage') || $can('mosque.view')],
                    ['route' => 'admin.users.index', 'active' => 'admin.users.*', 'label' => __('masjid.nav.users'), 'icon' => 'users', 'show' => $can('user.manage')],
                    ['route' => 'admin.settings.edit', 'active' => 'admin.settings.*', 'label' => __('masjid.nav.system_settings'), 'icon' => 'settings', 'show' => $can('system.manage')],
                    ['route' => 'admin.system.health', 'active' => 'admin.system.health', 'label' => __('masjid.nav.system_health'), 'icon' => 'activity', 'show' => $can('system.health')],
                    ['route' => 'admin.audit-logs.index', 'active' => 'admin.audit-logs.*', 'label' => __('masjid.nav.audit_logs'), 'icon' => 'shield', 'show' => $can('audit.view')],
                ],
            ],
        ];

        $visibleGroups = [];
        foreach ($rawGroups as $group) {
            $visibleItems = array_values(array_filter($group['items'], static fn (array $item): bool => $item['show']));
            if ($visibleItems === []) {
                continue;
            }

            $hasActive = false;
            foreach ($visibleItems as $item) {
                if (request()->routeIs($item['active'])) {
                    $hasActive = true;
                    break;
                }
            }

            $group['items'] = $visibleItems;
            $group['has_active'] = $hasActive;
            $group['labels'] = array_column($visibleItems, 'label');
            $visibleGroups[] = $group;
        }

        $expandAll = count($visibleGroups) <= 2;
        $initialOpenKeys = [];
        foreach ($visibleGroups as &$group) {
            if ($expandAll) {
                $group['default_open'] = true;
            }
            if ($group['default_open'] || $group['has_active']) {
                $initialOpenKeys[] = $group['key'];
            }
        }
        unset($group);

        return [
            'groups' => $visibleGroups,
            'initial_open_keys' => array_values(array_unique($initialOpenKeys)),
        ];
    }

    /**
     * @return list<string>
     */
    public static function roleLabelsFor(?User $user, ?string $mosqueId): array
    {
        if ($user === null || $mosqueId === null) {
            return [];
        }

        return $user->rolesForMosque($mosqueId)
            ->map(static fn ($role): string => Lang::has('masjid.roles.'.$role->slug)
                ? __('masjid.roles.'.$role->slug)
                : (string) $role->name)
            ->values()
            ->all();
    }
}
