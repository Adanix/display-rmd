<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['slug' => 'mosque.view', 'name' => 'View mosque profile', 'group' => 'mosque'],
            ['slug' => 'mosque.manage', 'name' => 'Manage mosque profile', 'group' => 'mosque'],
            ['slug' => 'mosque.manage_security', 'name' => 'Manage security mosque settings', 'group' => 'mosque'],

            ['slug' => 'prayer.view', 'name' => 'View prayer schedule', 'group' => 'prayer'],
            ['slug' => 'prayer.manage', 'name' => 'Manage prayer settings and sync', 'group' => 'prayer'],
            ['slug' => 'prayer.override', 'name' => 'Override prayer schedule dates', 'group' => 'prayer'],

            ['slug' => 'display.view', 'name' => 'View TV display status and preview', 'group' => 'display'],
            ['slug' => 'display.manage', 'name' => 'Manage playlist and display settings', 'group' => 'display'],
            ['slug' => 'display.emergency', 'name' => 'Trigger and end critical emergency overrides', 'group' => 'display'],

            ['slug' => 'content.view', 'name' => 'View mosque content', 'group' => 'content'],
            ['slug' => 'content.draft', 'name' => 'Create and edit content drafts', 'group' => 'content'],
            ['slug' => 'content.manage', 'name' => 'Publish and manage events, notices, Friday schedules', 'group' => 'content'],
            ['slug' => 'education.manage', 'name' => 'Prepare Islamic education content', 'group' => 'content'],
            ['slug' => 'education.review', 'name' => 'Review and approve Islamic education sources', 'group' => 'content'],
            ['slug' => 'media.manage', 'name' => 'Upload and manage media library', 'group' => 'content'],
            ['slug' => 'media.approve', 'name' => 'Approve media for TV display', 'group' => 'content'],

            ['slug' => 'finance.view_aggregate', 'name' => 'View approved finance aggregates', 'group' => 'finance'],
            ['slug' => 'finance.manage', 'name' => 'Manage fund accounts and finance ledger drafts', 'group' => 'finance'],
            ['slug' => 'finance.post', 'name' => 'Post and reverse finance ledger entries', 'group' => 'finance'],
            ['slug' => 'finance.report', 'name' => 'Generate and publish finance reports', 'group' => 'finance'],
            ['slug' => 'donation.manage', 'name' => 'Edit and verify QRIS and bank donation instructions', 'group' => 'finance'],
            ['slug' => 'donation.approve', 'name' => 'Approve QRIS and bank instructions for TV', 'group' => 'finance'],

            ['slug' => 'program.view', 'name' => 'View Ramadan and Qurban programs', 'group' => 'programs'],
            ['slug' => 'program.manage', 'name' => 'Manage Ramadan and Qurban programs', 'group' => 'programs'],

            ['slug' => 'device.view', 'name' => 'View TV devices', 'group' => 'devices'],
            ['slug' => 'device.pair', 'name' => 'Pair TV devices', 'group' => 'devices'],
            ['slug' => 'device.manage', 'name' => 'Pair, rotate, and revoke TV devices', 'group' => 'devices'],

            ['slug' => 'user.manage', 'name' => 'Manage users and roles', 'group' => 'admin'],
            ['slug' => 'system.manage', 'name' => 'Manage system settings', 'group' => 'admin'],
            ['slug' => 'audit.view', 'name' => 'View audit logs', 'group' => 'admin'],
            ['slug' => 'system.health', 'name' => 'View system health', 'group' => 'admin'],
        ];

        $permissionModels = [];
        foreach ($permissions as $item) {
            $permissionModels[$item['slug']] = Permission::query()->updateOrCreate(
                ['slug' => $item['slug']],
                ['name' => $item['name'], 'group' => $item['group']]
            );
        }

        $roleMatrix = [
            'super_admin' => [
                'name' => 'Super Admin',
                'description' => 'Akses penuh pengelolaan profil masjid, pengguna, perangkat TV, konten, keuangan, dan pengaturan sistem.',
                'permissions' => array_keys($permissionModels),
            ],
            'admin_takmir' => [
                'name' => 'Admin / Takmir',
                'description' => 'Mengelola konten operasional masjid, jadwal Jumat, daftar putar, tampilan TV, dan program musiman.',
                'permissions' => [
                    'mosque.view',
                    'mosque.manage',
                    'prayer.view',
                    'display.view',
                    'display.manage',
                    'content.view',
                    'content.draft',
                    'content.manage',
                    'education.manage',
                    'education.review',
                    'media.manage',
                    'media.approve',
                    'finance.view_aggregate',
                    'program.view',
                    'program.manage',
                    'device.view',
                    'audit.view',
                    'system.health',
                ],
            ],
            'treasurer' => [
                'name' => 'Bendahara',
                'description' => 'Mengelola buku kas, pos dana, laporan keuangan, serta verifikasi QRIS dan rekening donasi.',
                'permissions' => [
                    'mosque.view',
                    'display.view',
                    'content.view',
                    'finance.view_aggregate',
                    'finance.manage',
                    'finance.post',
                    'finance.report',
                    'donation.manage',
                    'program.view',
                    'media.manage',
                    'audit.view',
                ],
            ],
            'content_editor' => [
                'name' => 'Editor Konten',
                'description' => 'Menyiapkan draf kegiatan, pengumuman, materi edukasi Islam, dan unggahan media.',
                'permissions' => [
                    'mosque.view',
                    'display.view',
                    'content.view',
                    'content.draft',
                    'education.manage',
                    'media.manage',
                    'program.view',
                    'audit.view',
                ],
            ],
        ];

        foreach ($roleMatrix as $slug => $data) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $data['name'], 'description' => $data['description']]
            );

            $ids = collect($data['permissions'])
                ->map(fn (string $permSlug) => $permissionModels[$permSlug]->id)
                ->all();

            $role->permissions()->sync($ids);
        }
    }
}
