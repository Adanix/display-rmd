<?php

namespace App\Console\Commands;

use App\Models\DisplaySetting;
use App\Models\Mosque;
use App\Models\PrayerRule;
use App\Models\Role;
use App\Models\User;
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
        {--password= : Password (min 12 chars; omit to prompt securely)}
        {--mosque-name= : Mosque name if creating initial mosque record}
        {--mosque-address= : Mosque short address}
        {--timezone=Asia/Jakarta : IANA timezone}
        {--idempotent : Update role assignment if the user already exists}';

    protected $description = 'Provision the initial mosque and Super Admin account securely without logging credentials.';

    public function handle(RbacSeeder $rbacSeeder, DefaultFundAccountSeeder $fundSeeder): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Super Admin name'));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Super Admin email'))));
        $password = (string) ($this->option('password') ?: $this->secret('Super Admin password (minimum 12 characters)'));
        $timezone = (string) $this->option('timezone');

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Valid name and email address are required.');

            return self::FAILURE;
        }

        $minLength = (int) config('masjid.security.min_password_length', 12);
        if (mb_strlen($password) < $minLength) {
            $this->error("Password must be at least {$minLength} characters.");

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

        DB::transaction(function () use ($rbacSeeder, $fundSeeder, $name, $email, $password, $timezone, $existing): void {
            $rbacSeeder->run();

            $mosque = Mosque::query()->where('is_active', true)->first();

            if ($mosque === null) {
                $mosqueName = (string) ($this->option('mosque-name') ?: $this->ask('Mosque name'));
                $mosqueAddress = (string) ($this->option('mosque-address') ?: $this->ask('Mosque short address'));

                $mosque = Mosque::query()->create([
                    'name' => $mosqueName !== '' ? $mosqueName : 'Masjid Utama',
                    'slug' => Str::slug($mosqueName !== '' ? $mosqueName : 'masjid-utama').'-'.Str::lower(Str::random(4)),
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

            $user = $existing ?? User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'locale' => config('masjid.default_locale', 'id'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();

            $user->roles()->syncWithoutDetaching([
                $superAdminRole->id => ['mosque_id' => $mosque->id],
            ]);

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
        });

        $this->info("Super Admin provisioned for {$email}. Password was not logged.");

        return self::SUCCESS;
    }
}
