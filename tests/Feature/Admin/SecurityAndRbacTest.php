<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Mosque;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Database\Seeders\DefaultFundAccountSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndRbacTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosque;

    private User $superAdmin;

    private User $takmir;

    private User $treasurer;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosque = Mosque::factory()->create(['name' => 'Masjid An-Nur']);
        app(DefaultFundAccountSeeder::class)->seedForMosque($this->mosque);

        $this->superAdmin = $this->createUserWithRole('super_admin');
        $this->takmir = $this->createUserWithRole('admin_takmir');
        $this->treasurer = $this->createUserWithRole('treasurer');
        $this->editor = $this->createUserWithRole('content_editor');
    }

    public function test_role_matrix_enforces_server_side_authorization_across_all_modules(): void
    {
        // Guest cannot open admin routes
        $this->get('/admin')->assertRedirect(route('login'));

        // Inactive user is denied
        $inactive = User::factory()->inactive()->create();
        $this->actingAs($inactive)->get('/admin')->assertRedirect(route('login'));

        // Content Editor cannot access finance ledger, finance reports, users, or emergency overrides
        $this->actingAs($this->editor)->get(route('admin.finance.entries.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.finance.annual-summaries.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.finance.reports.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($this->editor)->post(route('admin.emergency-overrides.store'), [])->assertForbidden();

        // Treasurer cannot manage users or trigger critical emergencies, but CAN access finance ledger
        $this->actingAs($this->treasurer)->get(route('admin.finance.entries.index'))->assertOk();
        $this->actingAs($this->treasurer)->get(route('admin.finance.annual-summaries.index'))->assertOk();
        $this->actingAs($this->treasurer)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($this->treasurer)->post(route('admin.emergency-overrides.store'), [])->assertForbidden();

        // Admin / Takmir cannot access finance ledger, finance reports, audit logs, or user management, but CAN access events & display
        $this->actingAs($this->takmir)->get(route('admin.events.index'))->assertOk();
        $this->actingAs($this->takmir)->get(route('admin.display.index'))->assertOk();
        $this->actingAs($this->takmir)->get(route('admin.friday-schedules.index'))->assertOk();
        $this->actingAs($this->takmir)->get(route('admin.finance.entries.index'))->assertForbidden();
        $this->actingAs($this->takmir)->get(route('admin.finance.annual-summaries.index'))->assertForbidden();
        $this->actingAs($this->takmir)->get(route('admin.finance.reports.index'))->assertForbidden();
        $this->actingAs($this->takmir)->get(route('admin.audit-logs.index'))->assertForbidden();
        $this->actingAs($this->takmir)->get(route('admin.users.index'))->assertForbidden();

        // Treasurer is restricted to Finance & Donation (+ receipt/QRIS media)
        $this->actingAs($this->treasurer)->get(route('admin.finance.reports.index'))->assertOk();
        $this->actingAs($this->treasurer)->get(route('admin.ramadan.finance'))->assertOk();
        $this->actingAs($this->treasurer)->get(route('admin.media.index'))->assertOk();
        $this->actingAs($this->treasurer)->get(route('admin.display.index'))->assertForbidden();
        $this->actingAs($this->treasurer)->get(route('admin.friday-schedules.index'))->assertForbidden();
        $this->actingAs($this->treasurer)->get(route('admin.events.index'))->assertForbidden();
        $this->actingAs($this->treasurer)->get(route('admin.mosque-profile.edit'))->assertForbidden();
        $this->actingAs($this->treasurer)->get(route('admin.audit-logs.index'))->assertForbidden();

        // Content Editor is restricted to Content, Media & Education (not worship schedules, serambi, TV, or finance)
        $this->actingAs($this->editor)->get(route('admin.events.index'))->assertOk();
        $this->actingAs($this->editor)->get(route('admin.announcements.index'))->assertOk();
        $this->actingAs($this->editor)->get(route('admin.education.index'))->assertOk();
        $this->actingAs($this->editor)->get(route('admin.media.index'))->assertOk();
        $this->actingAs($this->editor)->get(route('admin.friday-schedules.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.kultum-schedules.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.phbi-events.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.serambi-bookings.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.display.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.ramadan.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.mosque-profile.edit'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('admin.audit-logs.index'))->assertForbidden();
    }

    public function test_dashboard_and_sidebar_separate_menus_by_role_department(): void
    {
        // Bendahara sees only Finance & Donation section + Finance Media link
        $this->actingAs($this->treasurer)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Bidang Keuangan &amp; Donasi', false)
            ->assertSee('Media Kwitansi &amp; QRIS', false)
            ->assertDontSee('Bidang Layar TV &amp; Perangkat', false)
            ->assertDontSee('Bidang Ibadah &amp; Dakwah', false)
            ->assertDontSee('Bidang Konten, Publikasi &amp; Media', false)
            ->assertDontSee('Bidang Layanan &amp; Program Musiman', false)
            ->assertDontSee('Bidang Administrasi &amp; Sistem', false);

        // Editor Konten sees only Content, Publication & Media section
        $this->actingAs($this->editor)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Bidang Konten, Publikasi &amp; Media', false)
            ->assertDontSee('Bidang Keuangan &amp; Donasi', false)
            ->assertDontSee('Bidang Layar TV &amp; Perangkat', false)
            ->assertDontSee('Bidang Ibadah &amp; Dakwah', false)
            ->assertDontSee('Bidang Layanan &amp; Program Musiman', false)
            ->assertDontSee('Bidang Administrasi &amp; Sistem', false);

        // Admin / Takmir sees operational departments, excluding Finance & Donations
        $this->actingAs($this->takmir)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Bidang Layar TV &amp; Perangkat', false)
            ->assertSee('Bidang Ibadah &amp; Dakwah', false)
            ->assertSee('Bidang Konten, Publikasi &amp; Media', false)
            ->assertSee('Bidang Layanan &amp; Program Musiman', false)
            ->assertSee('Bidang Administrasi &amp; Sistem', false)
            ->assertDontSee('Bidang Keuangan &amp; Donasi', false);

        // Super Admin sees all 6 separated department sections
        $this->actingAs($this->superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Bidang Layar TV &amp; Perangkat', false)
            ->assertSee('Bidang Ibadah &amp; Dakwah', false)
            ->assertSee('Bidang Konten, Publikasi &amp; Media', false)
            ->assertSee('Bidang Layanan &amp; Program Musiman', false)
            ->assertSee('Bidang Keuangan &amp; Donasi', false)
            ->assertSee('Bidang Administrasi &amp; Sistem', false);
    }

    public function test_super_admin_can_render_every_dashboard_screen_cleanly(): void
    {
        $routes = [
            'admin.dashboard',
            'admin.display.index',
            'admin.display.preview',
            'admin.display.playlist.index',
            'admin.display.settings.edit',
            'admin.prayer.schedule.index',
            'admin.prayer.settings.edit',
            'admin.friday-schedules.index',
            'admin.friday-schedules.create',
            'admin.kultum-schedules.index',
            'admin.kultum-schedules.create',
            'admin.phbi-events.index',
            'admin.events.index',
            'admin.events.create',
            'admin.announcements.index',
            'admin.announcements.create',
            'admin.education.index',
            'admin.education.create',
            'admin.media.index',
            'admin.finance.accounts.index',
            'admin.finance.entries.index',
            'admin.finance.annual-summaries.index',
            'admin.finance.reports.index',
            'admin.finance.donation-instructions.index',
            'admin.ramadan.index',
            'admin.ramadan.finance',
            'admin.qurban.index',
            'admin.devices.index',
            'admin.users.index',
            'admin.mosque-profile.edit',
            'admin.settings.edit',
            'admin.audit-logs.index',
            'admin.system.health',
        ];

        foreach ($routes as $routeName) {
            $response = $this->actingAs($this->superAdmin)->get(route($routeName));
            $response->assertOk();
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('Content-Security-Policy');
        }
    }

    public function test_mfa_routes_and_ui_are_removed_and_login_goes_straight_to_dashboard(): void
    {
        $this->post(route('login.store'), [
            'email' => $this->superAdmin->email,
            'password' => 'MasjidSecure#2026',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get('/admin/security/mfa')->assertNotFound();
        $this->get('/mfa/challenge')->assertNotFound();

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Keamanan Akun: Aktifkan MFA')
            ->assertDontSee('<span>MFA</span>', false);

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('MFA Aktif')
            ->assertDontSee('MFA Nonaktif')
            ->assertDontSee('MFA &amp; Status', false);
    }

    public function test_audit_log_redacts_secrets_and_is_append_only(): void
    {
        $audit = app(AuditLogService::class);
        $log = $audit->record(
            action: 'security.test',
            mosqueId: $this->mosque->id,
            actorUser: $this->superAdmin,
            after: [
                'password' => 'super-secret-pass',
                'raw_token' => 'abcdef123456',
                'safe_field' => 'visible',
            ],
        );

        $this->assertSame('[REDACTED]', $log->after_json['password']);
        $this->assertSame('[REDACTED]', $log->after_json['raw_token']);
        $this->assertSame('visible', $log->after_json['safe_field']);

        $this->expectException(\LogicException::class);
        AuditLog::query()->findOrFail($log->id)->delete();
    }

    public function test_idle_timeout_is_disabled_by_default_and_uses_expired_message_when_enabled(): void
    {
        config([
            'session.lifetime' => 43200,
            'masjid.security.idle_timeout_minutes' => 0,
            'masjid.security.absolute_session_hours' => 0,
        ]);

        $this->post(route('login.store'), [
            'email' => $this->superAdmin->email,
            'password' => 'MasjidSecure#2026',
        ])->assertRedirect(route('admin.dashboard'));

        $this->travel(15)->hours();

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('idleGuard(', false);

        // When explicitly enabled via config/env, expired idle session redirects with session_expired message
        config(['masjid.security.idle_timeout_minutes' => 30]);
        $this->travel(31)->minutes();

        $this->get(route('admin.display.playlist.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', __('masjid.messages.session_expired'));
    }

    private function createUserWithRole(string $roleSlug): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['mosque_id' => $this->mosque->id]);

        return $user;
    }
}
