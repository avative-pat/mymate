# Example plugins

These directories are **reference packages** for developing and testing MyMate plugins. They are
**not** auto-installed. Zip a folder (or call `PluginInstaller::installDirectory` in tests),
upload it under Settings → Plugins, then activate it.

Bundle layout:

- `plugin.json` — manifest (`id`, `name`, `version`, `bootstrap`, optional `autoload.psr-4`)
- `bootstrap.php` — returns the plugin class FQCN
- `src/` — PHP sources

Shipped examples:

- `noop` — self-test (loop tick + UI marker); used by core plugin tests
- `calix-smx` — first real plugin: SMx HTTPS settings + `GET /rest/v1/config/version` connection test
