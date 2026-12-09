# Example plugins

These directories are **reference packages** for developing and testing MyMate plugins. They are
**not** auto-installed. Zip a folder (or call `PluginInstaller::installDirectory` in tests),
upload it under Settings → Plugins, then activate it.

## Bundle layout

```
plugin.json          # required manifest
bootstrap.php        # required; returns the Plugin class FQCN (string)
src/                 # optional PHP (PSR-4 via manifest autoload.psr-4)
frontend/            # optional prebuilt SPA assets (js/css)
public/              # optional alternate static root (same rules as frontend/)
```

### `plugin.json`

```json
{
  "id": "my-plugin",
  "name": "My Plugin",
  "version": "0.1.0",
  "description": "…",
  "bootstrap": "bootstrap.php",
  "autoload": {
    "psr-4": { "Vendor\\MyPlugin\\": "src/" }
  },
  "frontend": {
    "js": "frontend/plugin.js",
    "css": "frontend/plugin.css"
  }
}
```

- `id`: `^[a-z0-9-]+$`
- Install extracts to `storage/app/plugins/{id}/`
- Only **active** plugins are bootstrapped (PHP) and may serve / load frontend assets
- Frontend JS should call `window.MyMatePlugins.register(id, { settingsPages, devicePanels, routes })`
- Core loads `frontend.js` (and optional css) only while active; deactivating unloads the script and unregisters contributions
- Asset URLs: `GET /api/plugins/{id}/assets/frontend/...` — 404 if inactive; paths cannot escape the plugin tree

### What a plugin may contribute

| Hook | Side |
|------|------|
| Credentials, loop ticks, settings schema, device types, poll methods (`Contributes*`) | PHP |
| Settings pages, nav routes, device panels | Prebuilt JS via `MyMatePlugins.register` |

#### `ContributesPollMethods`

Active plugins may register extra poll methods beyond SNMP / RouterOS / none:

```php
public function pollMethods(): array
{
    return [
        ['method' => 'smx', 'label' => 'Calix SMx'],
    ];
}
```

- Shown in device pickers via `GET /api/plugins` → `data.poll_methods` while the plugin is **active**
- Stored `devices.poll_method` values remain valid if the plugin is deactivated (no crash); status polling stops until the plugin is active again
- SNMP and RouterOS throughput paths stay unchanged

#### `ContributesDeviceTypes`

Active plugins may register extra device types beyond the core enum
(`router` / `switch` / `ap` / `server` / `internet` / `unknown`):

```php
public function deviceTypes(): array
{
    return [
        ['type' => 'olt', 'label' => 'OLT', 'abbr' => 'OLT'],
        ['type' => 'ont', 'label' => 'ONT', 'abbr' => 'ONT'],
    ];
}
```

- `type`: slug `^[a-z][a-z0-9_-]{0,31}$`, must not collide with a core value
- Shown in device / scope / outage pickers and badges only while the plugin is **active**
- Validation for new assignments uses core + active plugin types
- Devices that already store a plugin type keep that value if the plugin is deactivated or removed; the UI degrades the label/abbr from the slug
- Catalog: `GET /api/plugins` → `data.device_types` (core + active plugins)

## Shipped examples

- `noop` — self-test (loop tick + UI marker + sample settings page)
- `calix-smx` — Calix SMx (on the Phase 1 branch): HTTPS settings UI + device panel
