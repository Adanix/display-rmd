<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\TvDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditLogService
{
    /** @var list<string> */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'raw_token',
        'token_hash',
        'code',
        'code_hash',
        'secret',
        'mfa_secret',
        'mfa_recovery_codes',
        'account_number',
        'account_number_encrypted',
        'api_key',
        'authorization',
        'cookie',
        'pin',
        'otp',
        'passphrase',
        'private_key',
    ];

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        ?string $mosqueId = null,
        ?User $actorUser = null,
        ?TvDevice $actorDevice = null,
        Model|string|null $target = null,
        ?string $targetId = null,
        ?array $before = null,
        ?array $after = null,
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? ((! app()->runningInConsole() && app()->bound('request')) ? request() : null);

        $resolvedTargetType = $target instanceof Model ? $target::class : $target;
        $resolvedTargetId = $target instanceof Model ? (string) $target->getKey() : $targetId;
        $correlationId = Str::limit((string) ($req?->attributes->get('correlation_id') ?? Str::uuid()->toString()), 64, '');

        return AuditLog::query()->create([
            'mosque_id' => $mosqueId,
            'actor_user_id' => $actorUser?->id,
            'actor_device_id' => $actorDevice?->id,
            'action' => $action,
            'target_type' => $resolvedTargetType,
            'target_id' => $resolvedTargetId,
            'correlation_id' => $correlationId,
            'before_json' => $before !== null ? $this->redact($before) : null,
            'after_json' => $after !== null ? $this->redact($after) : null,
            'ip_address' => $req?->ip(),
            'user_agent' => $req !== null ? Str::limit((string) $req->userAgent(), 255, '') : null,
            'created_at' => now()->utc(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function redact(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (in_array($lowerKey, self::REDACTED_KEYS, true) || str_contains($lowerKey, 'secret') || str_contains($lowerKey, 'password') || str_contains($lowerKey, 'token')) {
                $clean[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->redact($value);

                continue;
            }

            if ($value instanceof \Stringable) {
                $clean[$key] = (string) $value;

                continue;
            }

            if (is_object($value)) {
                $clean[$key] = method_exists($value, 'toArray')
                    ? $this->redact((array) $value->toArray())
                    : $value::class;

                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }
}
