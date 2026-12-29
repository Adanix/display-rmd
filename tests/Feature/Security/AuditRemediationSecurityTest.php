<?php

namespace Tests\Feature\Security;

use App\Enums\DeviceStatus;
use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Models\FinanceReport;
use App\Models\FundAccount;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TvDevice;
use App\Models\User;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Finance\FinanceLedgerService;
use App\Services\Media\MediaProcessingService;
use App\Services\Tv\TvDeviceService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use LogicException;
use Tests\TestCase;

class AuditRemediationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Mosque $mosqueA;

    private Mosque $mosqueB;

    private User $superAdminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->mosqueA = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'is_active' => true]);
        $this->mosqueB = Mosque::factory()->create(['timezone' => 'Asia/Jakarta', 'is_active' => true]);

        $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
        $this->superAdminA = User::factory()->create(['is_active' => true, 'locale' => 'id']);
        $this->superAdminA->roles()->attach($superAdminRole->id, ['mosque_id' => $this->mosqueA->id]);
    }

    public function test_cross_tenant_user_update_is_blocked_and_self_or_last_super_admin_cannot_be_locked_out(): void
    {
        $editorRole = Role::query()->where('slug', 'content_editor')->firstOrFail();
        $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();

        $userB = User::factory()->create(['name' => 'Pengurus Masjid B', 'is_active' => true]);
        $userB->roles()->attach($editorRole->id, ['mosque_id' => $this->mosqueB->id]);

        // Cross-tenant IDOR attempt MUST return 404 without modifying userB
        $this->actingAs($this->superAdminA)
            ->put(route('admin.users.update', $userB), [
                'name' => 'Dibajak',
                'is_active' => false,
                'role_ids' => [$editorRole->id],
            ])
            ->assertNotFound();

        $this->assertSame('Pengurus Masjid B', $userB->fresh()->name);
        $this->assertTrue($userB->fresh()->is_active);

        // Self-deactivation blocked
        $this->actingAs($this->superAdminA)
            ->put(route('admin.users.update', $this->superAdminA), [
                'name' => $this->superAdminA->name,
                'is_active' => false,
                'role_ids' => [$superAdminRole->id],
            ])
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($this->superAdminA->fresh()->is_active);

        // Self super_admin demotion blocked
        $this->actingAs($this->superAdminA)
            ->put(route('admin.users.update', $this->superAdminA), [
                'name' => $this->superAdminA->name,
                'is_active' => true,
                'role_ids' => [$editorRole->id],
            ])
            ->assertSessionHasErrors('role_ids');
        $this->assertTrue($this->superAdminA->fresh()->isSuperAdmin($this->mosqueA->id));

        // Non-super-admin with user.manage cannot escalate to super_admin
        $customManagerRole = Role::query()->where('slug', 'admin_takmir')->firstOrFail();
        $userManagePermId = Permission::query()->where('slug', 'user.manage')->value('id');
        $customManagerRole->permissions()->syncWithoutDetaching([$userManagePermId]);

        $nonSuperManager = User::factory()->create(['is_active' => true]);
        $nonSuperManager->roles()->attach($customManagerRole->id, ['mosque_id' => $this->mosqueA->id]);

        $this->actingAs($nonSuperManager)
            ->post(route('admin.users.store'), [
                'name' => 'Escalated User',
                'email' => 'escalated@example.test',
                'password' => 'StrongPassword#2026',
                'role_ids' => [$superAdminRole->id],
                'locale' => 'id',
            ])
            ->assertForbidden();
    }

    public function test_svg_logo_upload_is_rejected_and_legacy_svg_is_served_sandboxed(): void
    {
        Storage::fake('local');

        $svgPayload = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $svgFile = UploadedFile::fake()->createWithContent('evil-logo.svg', $svgPayload);

        $this->actingAs($this->superAdminA)
            ->post(route('admin.media.store'), [
                'title' => 'Logo Berbahaya',
                'kind' => 'logo',
                'crop_mode' => 'contain',
                'file' => $svgFile,
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('media_assets', 0);

        // Legacy SVG stored before hardening must be served with sandbox CSP & attachment
        $path = "mosques/{$this->mosqueA->id}/media/legacy-logo.svg";
        Storage::disk('local')->put($path, $svgPayload);

        $legacySvg = MediaAsset::query()->create([
            'mosque_id' => $this->mosqueA->id,
            'kind' => 'logo',
            'title' => 'Legacy SVG',
            'storage_disk' => 'local',
            'object_key' => $path,
            'mime_type' => 'image/svg+xml',
            'size_bytes' => strlen($svgPayload),
            'checksum' => hash('sha256', $svgPayload),
            'crop_mode' => 'contain',
            'status' => 'approved',
            'show_in_gallery' => false,
            'uploaded_by' => $this->superAdminA->id,
        ]);

        $signedUrl = URL::temporarySignedRoute('display.media.show', now()->addMinutes(30), [
            'media' => $legacySvg->id,
            'variant' => 'original',
        ]);

        $response = $this->get($signedUrl);
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_oversized_correlation_id_does_not_crash_login_or_audit_logging(): void
    {
        $oversizedHeader = str_repeat('X', 250);

        $response = $this->withHeader('X-Correlation-ID', $oversizedHeader)
            ->post(route('login.store'), [
                'email' => $this->superAdminA->email,
                'password' => 'WrongPassword123!',
            ]);

        $response->assertSessionHasErrors('email');
        $returnedCid = (string) $response->headers->get('X-Correlation-ID');
        $this->assertLessThanOrEqual(64, strlen($returnedCid));
        $this->assertNotSame($oversizedHeader, $returnedCid);
    }

    public function test_tv_pairing_and_heartbeat_handle_long_user_agent_long_snapshot_version_and_empty_error_code(): void
    {
        $tvService = app(TvDeviceService::class);
        $generated = $tvService->generatePairingCode($this->mosqueA, 'TV Aula Utama', $this->superAdminA);

        $longUserAgent = 'Mozilla/5.0 (SMART-TV; LINUX; Tizen 6.5) AppleWebKit/537.36 '.str_repeat('VendorTag/', 20);

        $pairResponse = $this->withHeader('User-Agent', $longUserAgent)
            ->post(route('tv.pair.store'), [
                'pairing_code' => $generated['code'],
                'device_name' => 'TV Aula Utama',
                'resolution' => '1920x1080',
            ]);

        $pairResponse->assertRedirect(route('tv.player'));

        /** @var TvDevice $device */
        $device = TvDevice::query()->forMosque($this->mosqueA->id)->firstOrFail();
        $this->assertLessThanOrEqual(120, strlen((string) $device->browser_class));

        $cookieName = (string) config('masjid.security.tv_cookie_name', 'mdis_tv_device_token');
        $cookieVal = collect($pairResponse->headers->getCookies())
            ->first(fn ($c) => $c->getName() === $cookieName)
            ?->getValue();
        $this->assertNotEmpty($cookieVal);

        $longSnapshotVersion = '2026-12-30-v123-'.str_repeat('abcdef12', 4);

        $hbResponse = $this->withCredentials()
            ->withUnencryptedCookie($cookieName, (string) $cookieVal)
            ->postJson(route('tv.api.heartbeat'), [
                'app_version' => '1.0.0',
                'last_snapshot_version' => $longSnapshotVersion,
                'current_prayer_state' => 'NORMAL',
                'clock_offset_ms' => 12,
                'last_error_code' => '',
                'last_error_message' => '',
            ]);

        $hbResponse->assertOk();

        $device->refresh();
        $this->assertSame(substr($longSnapshotVersion, 0, 64), $device->last_snapshot_version);
        $this->assertNull($device->last_error_code);
        $this->assertSame(DeviceStatus::Online, $device->computedStatus());
    }

    public function test_media_rbac_separates_treasurer_receipts_from_content_editor_posters(): void
    {
        Storage::fake('local');

        $treasurerRole = Role::query()->where('slug', 'treasurer')->firstOrFail();
        $editorRole = Role::query()->where('slug', 'content_editor')->firstOrFail();

        $treasurer = User::factory()->create(['is_active' => true]);
        $treasurer->roles()->attach($treasurerRole->id, ['mosque_id' => $this->mosqueA->id]);

        $editor = User::factory()->create(['is_active' => true]);
        $editor->roles()->attach($editorRole->id, ['mosque_id' => $this->mosqueA->id]);

        $pngFile = UploadedFile::fake()->image('poster.png', 600, 800);

        // Treasurer MUST NOT upload poster images (only receipt)
        $this->actingAs($treasurer)
            ->post(route('admin.media.store'), [
                'title' => 'Poster oleh Bendahara',
                'kind' => 'image',
                'crop_mode' => 'contain',
                'file' => $pngFile,
            ])
            ->assertSessionHasErrors('kind');

        // Treasurer CAN upload receipt
        $receiptFile = UploadedFile::fake()->image('kwitansi.png', 400, 400);
        $this->actingAs($treasurer)
            ->post(route('admin.media.store'), [
                'title' => 'Kwitansi Listrik',
                'kind' => 'receipt',
                'crop_mode' => 'original',
                'file' => $receiptFile,
            ])
            ->assertRedirect();

        $receipt = MediaAsset::query()->where('kind', 'receipt')->firstOrFail();

        // Content editor MUST NOT upload receipt, nor delete treasurer's receipt
        $this->actingAs($editor)
            ->post(route('admin.media.store'), [
                'title' => 'Kwitansi Editor',
                'kind' => 'receipt',
                'crop_mode' => 'original',
                'file' => UploadedFile::fake()->image('kw2.png', 300, 300),
            ])
            ->assertSessionHasErrors('kind');

        $this->actingAs($editor)
            ->delete(route('admin.media.destroy', $receipt))
            ->assertForbidden();

        // Content editor uploads poster -> pending & NOT in gallery, and cannot toggleGallery without media.approve
        $this->actingAs($editor)
            ->post(route('admin.media.store'), [
                'title' => 'Poster Kajian',
                'kind' => 'image',
                'crop_mode' => 'contain',
                'show_in_gallery' => '1',
                'file' => UploadedFile::fake()->image('kajian.png', 600, 800),
            ])
            ->assertRedirect();

        $poster = MediaAsset::query()->where('kind', 'image')->firstOrFail();
        $this->assertSame('pending_approval', $poster->status);
        $this->assertFalse($poster->show_in_gallery);

        $this->actingAs($editor)
            ->post(route('admin.media.toggle-gallery', $poster))
            ->assertForbidden();
    }

    public function test_private_fund_account_is_excluded_from_public_tv_and_draft_reports_hidden_from_aggregate_viewer(): void
    {
        $publicAccount = FundAccount::query()->create([
            'mosque_id' => $this->mosqueA->id,
            'code' => 'KAS-OPS',
            'name' => 'Kas Operasional',
            'category' => 'operational',
            'is_active' => true,
            'show_on_tv' => true,
        ]);

        $privateAccount = FundAccount::query()->create([
            'mosque_id' => $this->mosqueA->id,
            'code' => 'KAS-PRIVAT',
            'name' => 'Dana Cadangan Rahasia',
            'category' => 'other',
            'is_active' => true,
            'show_on_tv' => false,
        ]);

        $ledger = app(FinanceLedgerService::class);

        $pubEntry = $ledger->createDraft($this->mosqueA, [
            'fund_account_id' => $publicAccount->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '1500000',
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'description' => 'Infaq Jumat Publik',
        ], $this->superAdminA);
        $ledger->postDraft($pubEntry, $this->superAdminA);

        $privEntry = $ledger->createDraft($this->mosqueA, [
            'fund_account_id' => $privateAccount->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '9000000',
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'description' => 'Dana Khusus Privat',
        ], $this->superAdminA);
        $ledger->postDraft($privEntry, $this->superAdminA);

        // Publish consolidated report (fund_account_id = null) so live TV widget & slide aggregate show_on_tv accounts only
        FinanceReport::query()->create([
            'mosque_id' => $this->mosqueA->id,
            'fund_account_id' => null,
            'period_type' => 'monthly',
            'period_label' => 'Laporan Publik Bulan Ini',
            'period_start' => now()->startOfMonth()->format('Y-m-d'),
            'period_end' => now()->format('Y-m-d'),
            'opening_balance' => '0.00',
            'total_income' => '1500000.00',
            'total_expense' => '0.00',
            'closing_balance' => '1500000.00',
            'status' => 'published',
            'version' => 1,
            'snapshot' => [],
            'generated_by' => $this->superAdminA->id,
            'generated_at' => now()->utc(),
            'approved_by' => $this->superAdminA->id,
            'approved_at' => now()->utc(),
            'published_at' => now()->utc(),
        ]);

        $payload = app(DisplaySnapshotService::class)->currentLivePayload($this->mosqueA);

        // Cash widget MUST ONLY sum public account (1.500.000), NEVER private account (9.000.000)
        $this->assertTrue($payload['cash_widget']['available']);
        $this->assertSame('Rp 1.500.000', $payload['cash_widget']['closing_balance']);

        $financeSlide = collect($payload['playlist'])->firstWhere('type', 'finance_summary');
        $this->assertNotNull($financeSlide);
        $descriptions = array_column($financeSlide['data']['income_entries'], 'description');
        $this->assertContains('Infaq Jumat Publik', $descriptions);
        $this->assertNotContains('Dana Khusus Privat', $descriptions);

        // Draft finance report must NOT leak to dashboard for finance.view_aggregate-only user (admin_takmir)
        FinanceReport::query()->create([
            'mosque_id' => $this->mosqueA->id,
            'fund_account_id' => $publicAccount->id,
            'period_type' => 'monthly',
            'period_label' => 'Draf Rahasia Desember',
            'period_start' => now()->startOfMonth()->format('Y-m-d'),
            'period_end' => now()->format('Y-m-d'),
            'opening_balance' => '0.00',
            'total_income' => '1500000.00',
            'total_expense' => '0.00',
            'closing_balance' => '1500000.00',
            'status' => 'draft',
            'version' => 1,
            'snapshot' => [],
            'generated_by' => $this->superAdminA->id,
            'generated_at' => now()->utc(),
        ]);

        $takmirRole = Role::query()->where('slug', 'admin_takmir')->firstOrFail();
        $takmir = User::factory()->create(['is_active' => true]);
        $takmir->roles()->attach($takmirRole->id, ['mosque_id' => $this->mosqueA->id]);

        $this->actingAs($takmir)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Draf Rahasia Desember');
    }

    public function test_finance_entry_model_blocks_delete_even_if_status_mutated_in_memory(): void
    {
        $account = FundAccount::query()->create([
            'mosque_id' => $this->mosqueA->id,
            'code' => 'KAS-OPS',
            'name' => 'Kas Operasional',
            'category' => 'operational',
            'is_active' => true,
            'show_on_tv' => true,
        ]);

        $ledger = app(FinanceLedgerService::class);
        $draft = $ledger->createDraft($this->mosqueA, [
            'fund_account_id' => $account->id,
            'entry_type' => FinanceEntryType::Income->value,
            'amount' => '250000',
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'description' => 'Infaq Terposting',
        ], $this->superAdminA);
        $posted = $ledger->postDraft($draft, $this->superAdminA);

        // Mutating in-memory attribute MUST NOT bypass immutable deleting() guard!
        $posted->status = FinanceEntryStatus::Draft;

        $this->expectException(LogicException::class);
        $posted->delete();
    }

    public function test_media_upload_and_delete_if_unused_work_cleanly_on_php85_and_remove_physical_files(): void
    {
        Storage::fake('local');

        $service = app(MediaProcessingService::class);
        $asset = $service->upload(
            $this->mosqueA,
            UploadedFile::fake()->image('clean-poster.png', 400, 600),
            'image',
            'Poster Uji PHP 8.5',
            $this->superAdminA,
            'contain',
            true,
        );

        Storage::disk('local')->assertExists($asset->object_key);
        $this->assertNotNull($asset->derivative_thumb_key);
        Storage::disk('local')->assertExists($asset->derivative_thumb_key);

        $origPath = $asset->object_key;
        $thumbPath = $asset->derivative_thumb_key;
        $tvPath = $asset->derivative_tv_key;

        $service->deleteIfUnused($asset, $this->superAdminA);

        $this->assertSoftDeleted('media_assets', ['id' => $asset->id]);
        Storage::disk('local')->assertMissing($origPath);
        Storage::disk('local')->assertMissing($thumbPath);
        if ($tvPath !== null) {
            Storage::disk('local')->assertMissing($tvPath);
        }
    }
}
