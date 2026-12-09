<?php

namespace App\Plugins\Contracts;

/**
 * A MyMate plugin loaded from an installed zip bundle. Manifest metadata is authoritative for
 * id/name/version in the catalog; the class may still expose {@see id()} for contribution wiring.
 * Inactive or uninstalled plugins must never run — callers go through {@see \App\Plugins\PluginManager}.
 */
interface Plugin
{
    /** Stable id (must match plugin.json "id"). */
    public function id(): string;

    public function name(): string;

    public function description(): string;
}
