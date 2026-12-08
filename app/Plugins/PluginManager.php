<?php

namespace App\Plugins;

use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesLoopTicks;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;
use App\Support\EngineLog;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Discovers first-party plugins from config, applies live enablement from {@see PluginSettings},
 * and exposes contribution hooks. Enable/disable is checked on each call so Settings toggles apply
 * without restarting `mymate:loop` (same idea as engine cadence Settings).
 */
class PluginManager
{
    /** @var array<string, Plugin>|null */
    private ?array $plugins = null;

    public function __construct(
        private Application $app,
        private PluginSettings $settings,
    ) {}

    /** @return list<Plugin> */
    public function all(): array
    {
        return array_values($this->plugins());
    }

    public function get(string $id): ?Plugin
    {
        return $this->plugins()[$id] ?? null;
    }

    public function enabled(string $id): bool
    {
        return $this->get($id) !== null && $this->settings->enabled($id);
    }

    public function setEnabled(string $id, bool $enabled): void
    {
        if ($this->get($id) === null) {
            throw new InvalidArgumentException("Unknown plugin [{$id}].");
        }

        $this->settings->setEnabled($id, $enabled);
    }

    /**
     * Admin / SPA listing payload.
     *
     * @return list<array{id: string, name: string, description: string, enabled: bool}>
     */
    public function catalog(): array
    {
        $out = [];
        foreach ($this->all() as $plugin) {
            $out[] = [
                'id' => $plugin->id(),
                'name' => $plugin->name(),
                'description' => $plugin->description(),
                'enabled' => $this->settings->enabled($plugin->id()),
            ];
        }

        return $out;
    }

    /**
     * UI features from enabled plugins only.
     *
     * @return list<array{id: string, label: string, plugin: string}>
     */
    public function uiFeatures(): array
    {
        $out = [];
        foreach ($this->enabledPlugins() as $plugin) {
            if (! $plugin instanceof ContributesUi) {
                continue;
            }
            foreach ($plugin->uiFeatures() as $feature) {
                $out[] = [
                    'id' => (string) $feature['id'],
                    'label' => (string) $feature['label'],
                    'plugin' => $plugin->id(),
                ];
            }
        }

        return $out;
    }

    /**
     * Credential type contributions from enabled plugins only.
     *
     * @return list<array{type: string, label: string, plugin: string}>
     */
    public function credentialTypes(): array
    {
        $out = [];
        foreach ($this->enabledPlugins() as $plugin) {
            if (! $plugin instanceof ContributesCredentials) {
                continue;
            }
            foreach ($plugin->credentialTypes() as $type) {
                $out[] = [
                    'type' => (string) $type['type'],
                    'label' => (string) $type['label'],
                    'plugin' => $plugin->id(),
                ];
            }
        }

        return $out;
    }

    /** Run loop hooks for every enabled plugin that opts in. Failures are logged, never fatal. */
    public function runLoopTicks(): void
    {
        foreach ($this->enabledPlugins() as $plugin) {
            if (! $plugin instanceof ContributesLoopTicks) {
                continue;
            }
            try {
                $plugin->onLoopTick();
            } catch (\Throwable $e) {
                EngineLog::warning('plugin: loop tick failed', [
                    'plugin' => $plugin->id(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** @return list<Plugin> */
    private function enabledPlugins(): array
    {
        $out = [];
        foreach ($this->all() as $plugin) {
            if ($this->settings->enabled($plugin->id())) {
                $out[] = $plugin;
            }
        }

        return $out;
    }

    /** @return array<string, Plugin> */
    private function plugins(): array
    {
        if ($this->plugins !== null) {
            return $this->plugins;
        }

        $definitions = config('mymate.plugins.definitions', []);
        if (! is_array($definitions)) {
            $definitions = [];
        }

        $loaded = [];
        foreach ($definitions as $id => $meta) {
            if (! is_string($id) || $id === '') {
                continue;
            }
            $class = is_array($meta) ? ($meta['class'] ?? null) : $meta;
            if (! is_string($class) || $class === '' || ! class_exists($class)) {
                EngineLog::warning('plugin: missing class', ['id' => $id, 'class' => $class]);

                continue;
            }

            $plugin = $this->app->make($class);
            if (! $plugin instanceof Plugin) {
                EngineLog::warning('plugin: class does not implement Plugin', ['id' => $id, 'class' => $class]);

                continue;
            }
            if ($plugin->id() !== $id) {
                EngineLog::warning('plugin: id mismatch', [
                    'config_id' => $id,
                    'plugin_id' => $plugin->id(),
                    'class' => $class,
                ]);

                continue;
            }

            $loaded[$id] = $plugin;
        }

        return $this->plugins = $loaded;
    }
}
