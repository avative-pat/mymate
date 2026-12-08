<?php

namespace App\Providers;

use App\Plugins\PluginManager;
use App\Plugins\PluginSettings;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the plugin registry. Individual plugins are constructed lazily by
 * {@see PluginManager} from `config('mymate.plugins.definitions')`.
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginSettings::class);
        $this->app->singleton(PluginManager::class);
    }
}
