<?php

namespace App\Support;

use App\Enums\PollMethod;
use App\Plugins\PluginManager;

/**
 * Core poll methods plus any contributed by **active** plugins (e.g. `smx` from Calix SMx).
 */
class PollMethods
{
    /**
     * Picker options for the SPA (core first, then active plugin methods).
     *
     * @return list<array{method: string, label: string, plugin: ?string}>
     */
    public static function options(): array
    {
        $out = [
            ['method' => PollMethod::Snmp->value, 'label' => 'SNMP v2c', 'plugin' => null],
            ['method' => PollMethod::RouterOs->value, 'label' => 'RouterOS API', 'plugin' => null],
            ['method' => PollMethod::None->value, 'label' => 'Ping only', 'plugin' => null],
        ];

        foreach (app(PluginManager::class)->pollMethods() as $opt) {
            $method = (string) ($opt['method'] ?? '');
            if ($method === '' || $method === PollMethod::Snmp->value
                || $method === PollMethod::RouterOs->value || $method === PollMethod::None->value) {
                continue;
            }
            $out[] = [
                'method' => $method,
                'label' => (string) ($opt['label'] ?? $method),
                'plugin' => (string) ($opt['plugin'] ?? ''),
            ];
        }

        return $out;
    }

    /** Human label for a stored method; unknown values fall back to the slug. */
    public static function label(string $method): string
    {
        foreach (self::options() as $opt) {
            if ($opt['method'] === $method) {
                return $opt['label'];
            }
        }

        return match ($method) {
            PollMethod::Smx->value => 'Calix SMx',
            default => $method,
        };
    }
}
