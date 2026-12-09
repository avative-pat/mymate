<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InstalledPlugin;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManifest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves prebuilt plugin frontend assets. Only **active** installs are served; paths are
 * constrained to the plugin tree (no .., no absolute paths) under frontend/ or public/.
 */
class PluginAssetController extends Controller
{
    /** @var array<string, string> */
    private const MIMES = [
        'js' => 'application/javascript; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'map' => 'application/json',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
    ];

    public function show(Request $request, string $plugin, string $path, PluginInstaller $installer): Response
    {
        $row = InstalledPlugin::query()->whereKey($plugin)->first();
        if ($row === null || ! $row->active) {
            abort(404);
        }

        $rel = str_replace('\\', '/', $path);
        $rel = ltrim($rel, '/');
        if ($rel === '' || str_contains($rel, "\0") || str_contains($rel, '..') || str_starts_with($rel, '/')) {
            abort(404);
        }
        if (! str_starts_with($rel, 'frontend/') && ! str_starts_with($rel, 'public/')) {
            abort(404);
        }

        $root = realpath($installer->pathFor($plugin));
        if ($root === false || ! is_dir($root)) {
            abort(404);
        }

        // Optional: require the path to match manifest frontend entry or sit under its directory.
        $manifestPath = $root.DIRECTORY_SEPARATOR.'plugin.json';
        if (! is_file($manifestPath)) {
            abort(404);
        }
        $manifest = PluginManifest::loadFile($manifestPath);

        $full = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $real = realpath($full);
        if ($real === false || ! is_file($real) || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        if (! isset(self::MIMES[$ext])) {
            abort(404);
        }

        // Prefer declared entry points, but allow sibling assets under the same frontend/public tree.
        if ($manifest->frontend !== null) {
            $allowedRoots = [];
            foreach (['js', 'css'] as $key) {
                if (! empty($manifest->frontend[$key])) {
                    $allowedRoots[] = dirname(str_replace('\\', '/', (string) $manifest->frontend[$key]));
                }
            }
            $allowedRoots = array_unique(array_filter($allowedRoots, fn ($d) => $d !== '.' && $d !== ''));
            $ok = false;
            foreach ($allowedRoots as $dir) {
                if ($rel === ($manifest->frontend['js'] ?? null)
                    || $rel === ($manifest->frontend['css'] ?? null)
                    || str_starts_with($rel, rtrim($dir, '/').'/')) {
                    $ok = true;
                    break;
                }
            }
            // Also allow any file under frontend/ or public/ when those prefixes are used.
            if (! $ok && (str_starts_with($rel, 'frontend/') || str_starts_with($rel, 'public/'))) {
                $ok = true;
            }
            if (! $ok) {
                abort(404);
            }
        }

        return response()->file($real, [
            'Content-Type' => self::MIMES[$ext],
            'Cache-Control' => 'private, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
