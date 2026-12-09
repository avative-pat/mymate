<?php

namespace App\Providers;

use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use Illuminate\Support\ServiceProvider;

/**
 * Installable plugin system. Bundles live under storage/app/plugins/{id}; only active rows in
 * `installed_plugins` are bootstrapped by {@see PluginManager}.
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginManager::class);
        $this->app->singleton(PluginInstaller::class);
    }
}
