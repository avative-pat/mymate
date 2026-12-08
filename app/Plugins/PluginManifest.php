<?php

namespace App\Plugins;

use InvalidArgumentException;

/**
 * Parsed `plugin.json` from an installable bundle.
 *
 * @phpstan-type AutoloadSpec array{psr-4?: array<string, string>}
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
        if ($bootstrap === '' || str_contains($bootstrap, '..') || str_starts_with($bootstrap, '/') || str_contains($bootstrap, '\\')) {
            throw new InvalidArgumentException('plugin.json "bootstrap" must be a relative file path.');
        }

        $autoload = $raw['autoload'] ?? [];
        if (! is_array($autoload)) {
            throw new InvalidArgumentException('plugin.json "autoload" must be an object when present.');
        }

        return new self(
            id: $id,
            name: $name,
            version: $version,
            description: trim((string) ($raw['description'] ?? '')),
            bootstrap: $bootstrap,
            autoload: $autoload,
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
}
