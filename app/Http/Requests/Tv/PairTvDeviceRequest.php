<?php

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

class PairTvDeviceRequest extends FormRequest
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
            'pairing_code' => ['required', 'string', 'regex:/^\d{8}$/'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'browser_class' => ['nullable', 'string', 'max:120'],
            'resolution' => ['nullable', 'string', 'max:32'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('pairing_code'))) {
            $this->merge([
                'pairing_code' => preg_replace('/\D+/', '', (string) $this->input('pairing_code')),
            ]);
        }
    }
}
