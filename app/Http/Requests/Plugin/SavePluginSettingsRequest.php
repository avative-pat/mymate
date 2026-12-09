<?php

namespace App\Http\Requests\Plugin;

use Illuminate\Foundation\Http\FormRequest;

class SavePluginSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // admin + plugin middleware
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Plugin-specific validation happens inside ContributesSettings::saveSettings().
        return [
            'settings' => ['sometimes', 'array'],
        ];
    }
}
