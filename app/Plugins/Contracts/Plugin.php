<?php

namespace App\Plugins\Contracts;

/**
 * A first-party MyMate plugin. Plugins are listed in `config/mymate.php` under `plugins.definitions`
 * and toggled from Settings. Disabled plugins must contribute nothing to polling, discovery, credentials,
 * or UI - callers always go through {@see \App\Plugins\PluginManager} which checks enablement live.
 */
interface Plugin
{
    /** Stable id used in config, settings storage, and the API (kebab-case). */
    public function id(): string;

    public function name(): string;

    public function description(): string;
}
