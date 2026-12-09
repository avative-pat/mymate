<?php

namespace App\Plugins;

use InvalidArgumentException;

/**
 * Parsed `plugin.json` from an installable bundle.
 *
 * @phpstan-type AutoloadSpec array{psr-4?: array<string, string>}
 * @phpstan-type FrontendSpec array{js?: string, css?: string}
 */
final class PluginManifest
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $description,
        public readonly string $bootstrap,
        /** @var AutoloadSpec */
        public readonly array $autoload,
        /** @var FrontendSpec|null Prebuilt SPA assets (js/css) loaded only while the plugin is active. */
        public readonly ?array $frontend,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $id = strtolower(trim((string) ($raw['id'] ?? '')));
        if ($id === '' || ! preg_match('/^[a-z0-9-]+$/', $id)) {
            throw new InvalidArgumentException('plugin.json "id" must be kebab-case letters, digits, and hyphens.');
        }

        $name = trim((string) ($raw['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('plugin.json "name" is required.');
        }

        $version = trim((string) ($raw['version'] ?? ''));
        if ($version === '') {
            throw new InvalidArgumentException('plugin.json "version" is required.');
        }

        $bootstrap = trim((string) ($raw['bootstrap'] ?? 'bootstrap.php'));
        self::assertSafeRelativePath($bootstrap, 'bootstrap');

        $autoload = $raw['autoload'] ?? [];
        if (! is_array($autoload)) {
            throw new InvalidArgumentException('plugin.json "autoload" must be an object when present.');
        }

        $frontend = null;
        if (array_key_exists('frontend', $raw) && $raw['frontend'] !== null) {
            if (! is_array($raw['frontend'])) {
                throw new InvalidArgumentException('plugin.json "frontend" must be an object when present.');
            }
            $js = isset($raw['frontend']['js']) ? trim((string) $raw['frontend']['js']) : '';
            $css = isset($raw['frontend']['css']) ? trim((string) $raw['frontend']['css']) : '';
            if ($js === '' && $css === '') {
                throw new InvalidArgumentException('plugin.json "frontend" needs a js and/or css path.');
            }
            if ($js !== '') {
                self::assertSafeRelativePath($js, 'frontend.js');
                self::assertFrontendAssetPath($js);
            }
            if ($css !== '') {
                self::assertSafeRelativePath($css, 'frontend.css');
                self::assertFrontendAssetPath($css);
            }
            $frontend = array_filter([
                'js' => $js !== '' ? $js : null,
                'css' => $css !== '' ? $css : null,
            ], fn ($v) => $v !== null);
        }

        return new self(
            id: $id,
            name: $name,
            version: $version,
            description: trim((string) ($raw['description'] ?? '')),
            bootstrap: $bootstrap,
            autoload: $autoload,
            frontend: $frontend,
        );
    }

    public static function loadFile(string $path): self
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException('plugin.json is missing.');
        }
        $json = file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException('plugin.json could not be read.');
        }
        $raw = json_decode($json, true);
        if (! is_array($raw)) {
            throw new InvalidArgumentException('plugin.json is not valid JSON.');
        }

        return self::fromArray($raw);
    }

    private static function assertSafeRelativePath(string $path, string $field): void
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, '\\')) {
            throw new InvalidArgumentException("plugin.json \"{$field}\" must be a relative file path without ..");
        }
    }

    /** Frontend assets must live under frontend/ (prebuilt) or public/. */
    private static function assertFrontendAssetPath(string $path): void
    {
        $norm = str_replace('\\', '/', $path);
        if (! str_starts_with($norm, 'frontend/') && ! str_starts_with($norm, 'public/')) {
            throw new InvalidArgumentException('plugin.json frontend assets must be under frontend/ or public/.');
        }
        if (! preg_match('/\.(js|css|map|woff2?|ttf|png|jpe?g|gif|svg|webp)$/i', $norm)) {
            throw new InvalidArgumentException('plugin.json frontend asset has an unsupported file type.');
        }
    }
}
