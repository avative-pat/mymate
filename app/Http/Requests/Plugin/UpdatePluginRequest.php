<?php

namespace App\Http\Requests\Plugin;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePluginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // admin middleware on the route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
        ];
    }
}
