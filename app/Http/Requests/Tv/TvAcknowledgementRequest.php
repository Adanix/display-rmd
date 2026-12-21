<?php

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

class TvAcknowledgementRequest extends FormRequest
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
            'event_type' => ['required', 'string', 'in:snapshot_activated,asset_failed,audio_played,audio_unavailable,mode_entered,emergency_displayed'],
            'snapshot_version' => ['nullable', 'string', 'max:64'],
            'state_event_key' => ['nullable', 'string', 'max:160'],
            'detail' => ['nullable', 'string', 'max:240'],
        ];
    }
}
