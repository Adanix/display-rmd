<?php

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

class TvHeartbeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'app_version' => ['nullable', 'string', 'max:40'],
            'browser_class' => ['nullable', 'string', 'max:120'],
            'resolution' => ['nullable', 'string', 'max:32'],
            'last_snapshot_version' => ['nullable', 'string', 'max:64'],
            'current_prayer_state' => ['nullable', 'string', 'max:32'],
            'current_slide_id' => ['nullable', 'string', 'max:64'],
            'clock_offset_ms' => ['nullable', 'integer', 'between:-86400000,86400000'],
            'audio_unlocked' => ['nullable', 'boolean'],
            'cache_metrics' => ['nullable', 'array'],
            'last_error_code' => ['nullable', 'string', 'max:80'],
            'last_error_message' => ['nullable', 'string', 'max:240'],
        ];
    }
}
