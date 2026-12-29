<?php

namespace App\Console\Commands;

use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\MosqueTimezone;
use Database\Seeders\DefaultFundAccountSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CreateMasjidAdminCommand extends Command
{
    protected $signature = 'masjid:admin:create
        {--name= : Super Admin full name}
        {--email= : Super Admin email address}
        {--password= : Deprecated — omit to prompt securely without exposing password in process lists}
        {--mosque-name= : Mosque name if creating initial mosque record}
        {--mosque-address= : Mosque short address}
        {--timezone=Asia/Jakarta : IANA timezone}
        {--idempotent : Update role assignment if the user already exists}';

    protected $description = 'Provision the initial mosque and Super Admin account securely without logging credentials.';

    public function handle(RbacSeeder $rbacSeeder, DefaultFundAccountSeeder $fundSeeder, AuditLogService $audit): int
    {
        $name = Str::limit(trim((string) ($this->option('name') ?: $this->ask('Super Admin name'))), 160, '');
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Super Admin email'))));
        $timezone = (string) $this->option('timezone');

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Valid name and email address are required.');

            return self::FAILURE;
        }

        try {
            MosqueTimezone::validate($timezone);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null && ! $this->option('idempotent')) {
            $this->error("User {$email} already exists. Pass --idempotent to confirm reusing the existing account.");

            return self::FAILURE;
        }

        $password = null;
        if ($existing === null) {
            if ($this->option('password') !== null && $this->option('password') !== '') {
                $this->warn('Passing --password via CLI exposes it in shell history and process lists. Prefer interactive prompt.');
            }
            $password = (string) ($this->option('password') ?: $this->secret('Super Admin password (minimum 12 characters)'));
            $minLength = (int) config('masjid.security.min_password_length', 12);
            if (mb_strlen($password) < $minLength) {
                $this->error("Password must be at least {$minLength} characters.");

                return self::FAILURE;
            }
        }

        $mosqueExists = Mosque::query()->where('is_active', true)->exists();
        $mosqueName = '';
        $mosqueAddress = '';

        if (! $mosqueExists) {
            $mosqueName = Str::limit(trim((string) ($this->option('mosque-name') ?: $this->ask('Mosque name'))), 160, '');
            $mosqueAddress = Str::limit(trim((string) ($this->option('mosque-address') ?: $this->ask('Mosque short address'))), 240, '');
        }

        /** @var array{mosque: Mosque, user: User} $provisioned */
        $provisioned = DB::transaction(function () use ($rbacSeeder, $fundSeeder, $name, $email, $password, $timezone, $existing, $mosqueName, $mosqueAddress): array {
            $rbacSeeder->run();

            $mosque = Mosque::query()->where('is_active', true)->orderBy('created_at')->first();

            if ($mosque === null) {
                $resolvedName = $mosqueName !== '' ? $mosqueName : 'Masjid Utama';
                $slugBase = Str::slug($resolvedName);
                $slug = ($slugBase !== '' ? $slugBase : 'masjid').'-'.Str::lower(Str::random(4));

                $mosque = Mosque::query()->create([
                    'name' => $resolvedName,
                    'slug' => $slug,
                    'short_address' => $mosqueAddress !== '' ? $mosqueAddress : 'Alamat belum dikonfirmasi',
                    'timezone' => $timezone,
                    'default_language' => config('masjid.default_locale', 'id'),
                    'display_language' => 'id',
                    'latitude' => config('masjid.khgt.default_latitude'),
                    'longitude' => config('masjid.khgt.default_longitude'),
                    'calendar_policy' => 'khgt',
                    'is_active' => true,
                ]);
            }

            if ($existing !== null) {
                if (! $existing->is_active) {
                    $existing->update(['is_active' => true]);
                }
                $user = $existing;
            } else {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => (string) $password,
                    'locale' => config('masjid.default_locale', 'id'),
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);
            }

            $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();

            $alreadyAssigned = DB::table('role_user')
                ->where('user_id', $user->id)
                ->where('role_id', $superAdminRole->id)
                ->where('mosque_id', $mosque->id)
                ->exists();

            if (! $alreadyAssigned) {
                DB::table('role_user')->insert([
                    'user_id' => $user->id,
                    'role_id' => $superAdminRole->id,
                    'mosque_id' => $mosque->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            PrayerRule::query()->firstOrCreate(
                ['mosque_id' => $mosque->id],
                array_merge(PrayerRule::defaultAttributes(), [
                    'timezone' => $mosque->timezone,
                    'updated_by' => $user->id,
                ])
            );

            DisplaySetting::query()->firstOrCreate(
                ['mosque_id' => $mosque->id],
                [
                    'settings' => DisplaySetting::defaultSettings(),
                    'version' => 1,
                    'updated_by' => $user->id,
                ]
            );

            $fundSeeder->seedForMosque($mosque, $user->id);

            return ['mosque' => $mosque, 'user' => $user];
        });

        $audit->record(
            action: $existing !== null ? 'user.super_admin_reprovisioned' : 'user.super_admin_provisioned',
            mosqueId: $provisioned['mosque']->id,
            actorUser: $provisioned['user'],
            target: $provisioned['user'],
            after: ['email' => $email, 'idempotent' => (bool) $this->option('idempotent')],
        );

        $this->info("Super Admin provisioned for {$email}. Password was not logged.");

        return self::SUCCESS;
    }
}
