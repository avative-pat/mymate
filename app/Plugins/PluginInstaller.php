<?php

namespace App\Plugins;

use App\Models\InstalledPlugin;
use App\Support\EngineLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Install / remove WordPress-style plugin zips under storage/app/plugins/{id}.
 */
class PluginInstaller
{
    public function __construct(private PluginManager $manager) {}

    public function rootPath(): string
    {
        return storage_path('app/plugins');
    }

    public function pathFor(string $id): string
    {
        return $this->rootPath().DIRECTORY_SEPARATOR.$id;
    }

    /** Install from an uploaded zip (admin UI). */
    public function installUpload(UploadedFile $file): InstalledPlugin
    {
        $max = (int) config('mymate.plugins.max_upload_bytes', 5_000_000);
        if ($file->getSize() !== false && $file->getSize() > $max) {
            throw new InvalidArgumentException('Plugin zip is too large.');
        }
        $path = $file->getRealPath();
        if ($path === false || ! is_file($path)) {
            throw new InvalidArgumentException('Uploaded plugin zip could not be read.');
        }

        return $this->installZip($path);
    }

    /** Install from a zip path on disk (tests / CLI). */
    public function installZip(string $zipPath): InstalledPlugin
    {
        if (! is_file($zipPath)) {
            throw new InvalidArgumentException('Plugin zip not found.');
        }

        $extractRoot = sys_get_temp_dir().'/mymate-plugin-extract-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($extractRoot);

        try {
            $this->extractZipSafely($zipPath, $extractRoot);
            $bundleRoot = $this->locateBundleRoot($extractRoot);
            $manifest = PluginManifest::loadFile($bundleRoot.DIRECTORY_SEPARATOR.'plugin.json');
            $bootstrap = $bundleRoot.DIRECTORY_SEPARATOR.$manifest->bootstrap;
            if (! is_file($bootstrap)) {
                throw new InvalidArgumentException("Bootstrap file [{$manifest->bootstrap}] is missing.");
            }

            $dest = $this->pathFor($manifest->id);
            File::ensureDirectoryExists($this->rootPath());

            return DB::transaction(function () use ($manifest, $bundleRoot, $dest): InstalledPlugin {
                if (InstalledPlugin::query()->whereKey($manifest->id)->exists()) {
                    throw new InvalidArgumentException("Plugin [{$manifest->id}] is already installed. Remove it first.");
                }

                if (is_dir($dest)) {
                    File::deleteDirectory($dest);
                }
                // Move the staged tree into storage (rename when possible).
                if (! @rename($bundleRoot, $dest)) {
                    File::copyDirectory($bundleRoot, $dest);
                    File::deleteDirectory($bundleRoot);
                }

                $row = InstalledPlugin::query()->create([
                    'id' => $manifest->id,
                    'name' => $manifest->name,
                    'version' => $manifest->version,
                    'description' => $manifest->description !== '' ? $manifest->description : null,
                    'active' => false,
                ]);

                $this->manager->forget();

                return $row;
            });
        } catch (Throwable $e) {
            EngineLog::warning('plugin: install failed', ['error' => $e->getMessage()]);
            throw $e;
        } finally {
            if (is_dir($extractRoot)) {
                File::deleteDirectory($extractRoot);
            }
        }
    }

    /** Install from an already-unpacked directory (examples/ in tests). */
    public function installDirectory(string $dir): InstalledPlugin
    {
        $manifest = PluginManifest::loadFile(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'plugin.json');
        $zip = $this->zipDirectory($dir, $manifest->id);

        try {
            return $this->installZip($zip);
        } finally {
            @unlink($zip);
        }
    }

    public function uninstall(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $row = InstalledPlugin::query()->whereKey($id)->first();
            if ($row === null) {
                throw new InvalidArgumentException("Plugin [{$id}] is not installed.");
            }
            $row->delete();
            $path = $this->pathFor($id);
            if (is_dir($path)) {
                File::deleteDirectory($path);
            }
            $this->manager->forget();
        });
    }

    public function setActive(string $id, bool $active): InstalledPlugin
    {
        $row = InstalledPlugin::query()->whereKey($id)->first();
        if ($row === null) {
            throw new InvalidArgumentException("Plugin [{$id}] is not installed.");
        }
        $row->update(['active' => $active]);
        $this->manager->forget();

        return $row->fresh();
    }

    private function extractZipSafely(string $zipPath, string $dest): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new InvalidArgumentException('Could not open the plugin zip.');
        }

        try {
            $destReal = realpath($dest);
            if ($destReal === false) {
                throw new RuntimeException('Extract destination is missing.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name === false) {
                    continue;
                }
                $name = str_replace('\\', '/', $name);
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if (str_contains($name, "\0") || str_starts_with($name, '/') || str_contains($name, '..')) {
                    throw new InvalidArgumentException('Plugin zip contains an unsafe path.');
                }
                $target = $destReal.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $name);
                $parent = dirname($target);
                File::ensureDirectoryExists($parent);
                $parentReal = realpath($parent);
                if ($parentReal === false || ! str_starts_with($parentReal, $destReal)) {
                    throw new InvalidArgumentException('Plugin zip failed the path check (zip slip).');
                }
                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new InvalidArgumentException("Could not read [{$name}] from the zip.");
                }
                try {
                    $out = fopen($target, 'wb');
                    if ($out === false) {
                        throw new RuntimeException("Could not write [{$name}].");
                    }
                    try {
                        stream_copy_to_stream($stream, $out);
                    } finally {
                        fclose($out);
                    }
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /** Bundle root = directory that contains plugin.json (zip root or one nested folder). */
    private function locateBundleRoot(string $extractRoot): string
    {
        if (is_file($extractRoot.DIRECTORY_SEPARATOR.'plugin.json')) {
            return $extractRoot;
        }
        $kids = array_values(array_filter(scandir($extractRoot) ?: [], fn ($n) => $n !== '.' && $n !== '..'));
        if (count($kids) === 1) {
            $only = $extractRoot.DIRECTORY_SEPARATOR.$kids[0];
            if (is_dir($only) && is_file($only.DIRECTORY_SEPARATOR.'plugin.json')) {
                return $only;
            }
        }
        throw new InvalidArgumentException('plugin.json not found at the zip root (or inside a single top-level folder).');
    }

    private function zipDirectory(string $dir, string $id): string
    {
        $zipPath = sys_get_temp_dir()."/mymate-{$id}-".bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create a zip for the plugin directory.');
        }
        $dir = realpath($dir);
        if ($dir === false) {
            throw new InvalidArgumentException('Plugin directory not found.');
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }
            $full = $file->getPathname();
            $local = substr($full, strlen($dir) + 1);
            $zip->addFile($full, str_replace('\\', '/', $local));
        }
        $zip->close();

        return $zipPath;
    }
}
