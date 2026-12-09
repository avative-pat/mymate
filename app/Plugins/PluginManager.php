<?php

namespace App\Plugins;

use App\Models\InstalledPlugin;
use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesDeviceDownSignals;
use App\Plugins\Contracts\ContributesDeviceTypes;
use App\Plugins\Contracts\ContributesLoopTicks;
use App\Plugins\Contracts\ContributesPollMethods;
use App\Plugins\Contracts\ContributesSettings;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;
use App\Support\EngineLog;
use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Loads **installed + active** plugins from disk (storage/app/plugins/{id}) and exposes
 * contribution hooks. Inactive or missing plugins contribute nothing. Call {@see forget()}
 * after install/activate/uninstall so the next request reloads.
 */
class PluginManager
{
    /** @var array<string, Plugin>|null */
    private ?array $active = null;

    /** @var list<ClassLoader> */
    private array $loaders = [];

    public function __construct(private Application $app) {}

    public function forget(): void
    {
        foreach ($this->loaders as $loader) {
            $loader->unregister();
        }
        $this->loaders = [];
        $this->active = null;
    }

    public function active(string $id): bool
    {
        return isset($this->activePlugins()[$id]);
    }

    public function getActive(string $id): ?Plugin
    {
        return $this->activePlugins()[$id] ?? null;
    }

    /**
     * Catalog of every installed plugin (active or not) for the management UI.
     *
     * @return list<array{id: string, name: string, version: string, description: string, active: bool, has_settings: bool, frontend: ?array{js?: string, css?: string}}>
     */
    public function catalog(): array
    {
        $out = [];
        foreach (InstalledPlugin::query()->orderBy('name')->get() as $row) {
            $plugin = $this->active($row->id) ? $this->getActive($row->id) : null;
            $out[] = [
                'id' => $row->id,
                'name' => $row->name,
                'version' => $row->version,
                'description' => (string) ($row->description ?? ''),
                'active' => (bool) $row->active,
                'has_settings' => $plugin instanceof ContributesSettings,
                // Asset URLs only while active — inactive plugins must not be loadable by the SPA.
                'frontend' => $row->active ? $this->frontendUrls($row->id) : null,
            ];
        }

        return $out;
    }

    /**
     * Absolute API URLs for an active plugin's prebuilt frontend entry points, or null.
     *
     * @return array{js?: string, css?: string}|null
     */
    public function frontendUrls(string $id): ?array
    {
        $path = storage_path('app/plugins/'.$id.'/plugin.json');
        if (! is_file($path)) {
            return null;
        }
        try {
            $manifest = PluginManifest::loadFile($path);
        } catch (\InvalidArgumentException) {
            return null;
        }
        if ($manifest->frontend === null || $manifest->frontend === []) {
            return null;
        }
        $out = [];
        foreach (['js', 'css'] as $key) {
            if (! empty($manifest->frontend[$key])) {
                $rel = ltrim(str_replace('\\', '/', (string) $manifest->frontend[$key]), '/');
                $out[$key] = url('/api/plugins/'.$id.'/assets/'.$rel);
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * @return list<array{id: string, label: string, plugin: string}>
     */
    public function uiFeatures(): array
    {
        $out = [];
        foreach ($this->activePlugins() as $plugin) {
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
     * @return list<array{type: string, label: string, plugin: string}>
     */
    public function credentialTypes(): array
    {
        $out = [];
        foreach ($this->activePlugins() as $plugin) {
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

    /**
     * @return list<array{type: string, label: string, abbr?: string, plugin: string}>
     */
    public function deviceTypes(): array
    {
        $out = [];
        foreach ($this->activePlugins() as $plugin) {
            if (! $plugin instanceof ContributesDeviceTypes) {
                continue;
            }
            try {
                foreach ($plugin->deviceTypes() as $type) {
                    $out[] = [
                        'type' => (string) ($type['type'] ?? ''),
                        'label' => (string) ($type['label'] ?? ''),
                        'abbr' => isset($type['abbr']) ? (string) $type['abbr'] : null,
                        'plugin' => $plugin->id(),
                    ];
                }
            } catch (\Throwable $e) {
                EngineLog::warning('plugin: deviceTypes failed', [
                    'plugin' => $plugin->id(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $out;
    }

    /**
     * @return list<array{method: string, label: string, plugin: string}>
     */
    public function pollMethods(): array
    {
        $out = [];
        foreach ($this->activePlugins() as $plugin) {
            if (! $plugin instanceof ContributesPollMethods) {
                continue;
            }
            try {
                foreach ($plugin->pollMethods() as $method) {
                    $slug = (string) ($method['method'] ?? '');
                    if ($slug === '') {
                        continue;
                    }
                    $out[] = [
                        'method' => $slug,
                        'label' => (string) ($method['label'] ?? $slug),
                        'plugin' => $plugin->id(),
                    ];
                }
            } catch (\Throwable $e) {
                EngineLog::warning('plugin: pollMethods failed', [
                    'plugin' => $plugin->id(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $out;
    }

    public function runLoopTicks(): void
    {
        foreach ($this->activePlugins() as $plugin) {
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

    /**
     * Extra DeviceDown messages from active plugins (device id => message).
     * First plugin to claim a device wins when several contribute the same id.
     *
     * @return array<int, string>
     */
    public function deviceDownSignals(): array
    {
        $out = [];
        foreach ($this->activePlugins() as $plugin) {
            if (! $plugin instanceof ContributesDeviceDownSignals) {
                continue;
            }
            try {
                foreach ($plugin->deviceDownSignals() as $deviceId => $message) {
                    $id = (int) $deviceId;
                    if ($id < 1 || isset($out[$id]) || ! is_string($message) || $message === '') {
                        continue;
                    }
                    $out[$id] = $message;
                }
            } catch (\Throwable $e) {
                EngineLog::warning('plugin: deviceDownSignals failed', [
                    'plugin' => $plugin->id(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $out;
    }

    /** @return array<string, Plugin> */
    private function activePlugins(): array
    {
        if ($this->active !== null) {
            return $this->active;
        }

        $loaded = [];
        foreach (InstalledPlugin::query()->where('active', true)->get() as $row) {
            try {
                $plugin = $this->bootInstalled($row);
                $loaded[$plugin->id()] = $plugin;
            } catch (\Throwable $e) {
                EngineLog::warning('plugin: failed to boot', [
                    'id' => $row->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->active = $loaded;
    }

    private function bootInstalled(InstalledPlugin $row): Plugin
    {
        $path = storage_path('app/plugins/'.$row->id);
        $manifest = PluginManifest::loadFile($path.DIRECTORY_SEPARATOR.'plugin.json');
        if ($manifest->id !== $row->id) {
            throw new InvalidArgumentException("Installed id [{$row->id}] does not match manifest [{$manifest->id}].");
        }

        $this->registerAutoload($path, $manifest);

        $bootstrap = $path.DIRECTORY_SEPARATOR.$manifest->bootstrap;
        /** @var mixed $result */
        $result = require $bootstrap;
        $class = is_string($result) ? $result : null;
        if (! is_string($class) || $class === '' || ! class_exists($class)) {
            throw new InvalidArgumentException("Bootstrap for [{$row->id}] must return a plugin class name.");
        }

        $plugin = $this->app->make($class);
        if (! $plugin instanceof Plugin) {
            throw new InvalidArgumentException("[{$class}] does not implement Plugin.");
        }
        if ($plugin->id() !== $row->id) {
            throw new InvalidArgumentException("Plugin class id [{$plugin->id()}] does not match install id [{$row->id}].");
        }

        return $plugin;
    }

    private function registerAutoload(string $path, PluginManifest $manifest): void
    {
        $map = $manifest->autoload['psr-4'] ?? [];
        if (! is_array($map) || $map === []) {
            return;
        }
        $loader = new ClassLoader;
        foreach ($map as $namespace => $rel) {
            if (! is_string($namespace) || ! is_string($rel)) {
                continue;
            }
            $rel = str_replace(['..', '\\'], ['', '/'], $rel);
            $dir = $path.DIRECTORY_SEPARATOR.trim($rel, '/');
            $loader->addPsr4($namespace, $dir);
        }
        $loader->register(true);
        $this->loaders[] = $loader;
    }
}
