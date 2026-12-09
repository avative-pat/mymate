<?php

namespace App\Support;

use App\Plugins\PluginManager;

/**
 * Core credential types plus any contributed by **active** plugins (e.g. `smx` from Calix SMx).
 */
class CredentialTypes
{
    /** @var list<string> */
    public const CORE = ['snmp', 'routeros', 'ssh'];

    /** @return list<string> */
    public static function allowed(): array
    {
        $extra = [];
        foreach (app(PluginManager::class)->credentialTypes() as $type) {
            $extra[] = (string) $type['type'];
        }

        return array_values(array_unique([...self::CORE, ...$extra]));
    }

    /** @return list<string> */
    public static function pluginTypes(): array
    {
        return array_values(array_diff(self::allowed(), self::CORE));
    }
}
