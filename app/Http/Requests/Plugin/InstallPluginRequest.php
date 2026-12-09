<?php

namespace App\Http\Requests\Plugin;

use Illuminate\Foundation\Http\FormRequest;

class InstallPluginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // admin middleware on the route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $maxKb = (int) ceil(((int) config('mymate.plugins.max_upload_bytes', 5_000_000)) / 1024);

        return [
            'bundle' => ['required', 'file', 'mimes:zip', 'max:'.$maxKb],
        ];
    }
}
