<?php

namespace App\Support;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Plugins\PluginManager;

/**
 * Core device types plus any contributed by **active** plugins (e.g. `olt` / `ont` from Calix SMx).
 */
class DeviceTypes
{
    /** Max length for a type slug (core + plugin). */
    public const MAX_LEN = 32;

    /**
     * Types an operator may assign right now (core enum + active plugins).
     *
     * @return list<string>
     */
    public static function allowed(): array
    {
        $extra = [];
        foreach (self::pluginOptions() as $opt) {
            $extra[] = $opt['type'];
        }

        return array_values(array_unique([...self::coreValues(), ...$extra]));
    }

    /**
     * Types usable in filters/scopes that must keep working after a plugin is removed:
     * allowed types plus any value still stored on a device.
     *
     * @return list<string>
     */
    public static function filterable(): array
    {
        $stored = Device::query()
            ->whereNotNull('device_type')
            ->distinct()
            ->pluck('device_type')
            ->map(static fn ($t) => (string) $t)
            ->all();

        return array_values(array_unique([...self::allowed(), ...$stored]));
    }

    /**
     * Picker options for the SPA (core first, then active plugin types).
     *
     * @return list<array{type: string, label: string, abbr: string, plugin: ?string}>
     */
    public static function options(): array
    {
        $out = [];
        foreach (DeviceType::cases() as $case) {
            $out[] = [
                'type' => $case->value,
                'label' => self::coreLabel($case),
                'abbr' => self::coreAbbr($case),
                'plugin' => null,
            ];
        }
        foreach (self::pluginOptions() as $opt) {
            $out[] = $opt;
        }

        return $out;
    }

    /**
     * Human label for a stored type. Unknown / inactive-plugin types degrade to a titled slug.
     */
    public static function label(string $type): string
    {
        foreach (self::options() as $opt) {
            if ($opt['type'] === $type) {
                return $opt['label'];
            }
        }

        return self::degradedLabel($type);
    }

    /**
     * Short badge text for a stored type.
     */
    public static function abbr(string $type): string
    {
        foreach (self::options() as $opt) {
            if ($opt['type'] === $type) {
                return $opt['abbr'];
            }
        }

        $slug = self::normalize($type);
        if ($slug === '') {
            return 'DEV';
        }

        return strtoupper(substr(str_replace(['-', '_'], '', $slug), 0, 3));
    }

    /**
     * Keep a stored/imported type when it looks like a slug; otherwise fall back to unknown.
     * Does not require the contributing plugin to still be active.
     */
    public static function coerceStored(string $type): string
    {
        $slug = self::normalize($type);
        if ($slug === '' || ! self::isSlug($slug)) {
            return DeviceType::Unknown->value;
        }

        return $slug;
    }

    public static function isAllowed(string $type): bool
    {
        return in_array(self::normalize($type), self::allowed(), true);
    }

    /** @return list<string> */
    public static function coreValues(): array
    {
        return array_map(static fn (DeviceType $t): string => $t->value, DeviceType::cases());
    }

    /**
     * @return list<array{type: string, label: string, abbr: string, plugin: string}>
     */
    public static function pluginOptions(): array
    {
        $out = [];
        $seen = array_flip(self::coreValues());
        foreach (app(PluginManager::class)->deviceTypes() as $row) {
            $type = self::normalize((string) ($row['type'] ?? ''));
            if ($type === '' || ! self::isSlug($type) || isset($seen[$type])) {
                continue;
            }
            $seen[$type] = true;
            $label = trim((string) ($row['label'] ?? ''));
            $abbr = strtoupper(trim((string) ($row['abbr'] ?? '')));
            if ($abbr === '') {
                $abbr = strtoupper(substr(str_replace(['-', '_'], '', $type), 0, 3));
            }
            $out[] = [
                'type' => $type,
                'label' => $label !== '' ? $label : self::degradedLabel($type),
                'abbr' => substr($abbr, 0, 4),
                'plugin' => (string) ($row['plugin'] ?? ''),
            ];
        }

        return $out;
    }

    public static function normalize(string $type): string
    {
        return strtolower(trim($type));
    }

    public static function isSlug(string $type): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_-]{0,'.(self::MAX_LEN - 1).'}$/', $type);
    }

    private static function degradedLabel(string $type): string
    {
        $slug = self::normalize($type);
        if ($slug === '') {
            return 'Unknown';
        }

        return ucwords(str_replace(['-', '_'], ' ', $slug));
    }

    private static function coreLabel(DeviceType $type): string
    {
        return match ($type) {
            DeviceType::Router => 'Router',
            DeviceType::Switch => 'Switch',
            DeviceType::Ap => 'Access point',
            DeviceType::Server => 'Server',
            DeviceType::Internet => 'Internet',
            DeviceType::Unknown => 'Unknown',
        };
    }

    private static function coreAbbr(DeviceType $type): string
    {
        return match ($type) {
            DeviceType::Internet => 'NET',
            DeviceType::Router => 'RTR',
            DeviceType::Switch => 'SW',
            DeviceType::Ap => 'AP',
            DeviceType::Server => 'SRV',
            DeviceType::Unknown => 'DEV',
        };
    }
}
