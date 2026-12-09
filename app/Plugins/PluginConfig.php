<?php

namespace App\Plugins;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/**
 * Per-plugin key/value bag in the `settings` table (`plugin.{id}.config`). Secrets may be
 * stored encrypted under nested keys the plugin manages itself.
 */
class PluginConfig
{
    public function __construct(private string $pluginId) {}

    public static function for(string $pluginId): self
    {
        return new self($pluginId);
    }

    private function key(): string
    {
        return 'plugin.'.$this->pluginId.'.config';
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $raw = Setting::where('key', $this->key())->first()?->value;

        return is_array($raw) ? $raw : [];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param  array<string, mixed>  $values */
    public function put(array $values): void
    {
        Setting::updateOrCreate(['key' => $this->key()], [
            'type' => 'plugin',
            'value' => $values,
        ]);
    }

    public function encrypt(string $plain): string
    {
        return Crypt::encryptString($plain);
    }

    public function decrypt(?string $cipher): string
    {
        if ($cipher === null || $cipher === '') {
            return '';
        }
        try {
            return Crypt::decryptString($cipher);
        } catch (\Throwable) {
            return '';
        }
    }
}
