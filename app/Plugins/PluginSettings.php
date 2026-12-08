<?php

namespace App\Plugins;

use App\Models\Setting;

/**
 * Per-plugin enable flags stored in the `settings` table. Missing keys mean disabled - plugins
 * stay off until an admin turns them on in Settings (Pat's Phase 0 decision).
 */
class PluginSettings
{
    public const KEY = 'plugins.enabled';

    /** @return array<string, bool> */
    private function map(): array
    {
        $raw = Setting::where('key', self::KEY)->first()?->value;
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $id => $enabled) {
            if (is_string($id) && $id !== '') {
                $out[$id] = (bool) $enabled;
            }
        }

        return $out;
    }

    public function enabled(string $id): bool
    {
        return (bool) ($this->map()[$id] ?? false);
    }

    public function setEnabled(string $id, bool $enabled): void
    {
        $map = $this->map();
        $map[$id] = $enabled;

        Setting::updateOrCreate(['key' => self::KEY], [
            'type' => 'plugins',
            'value' => $map,
        ]);
    }
}
