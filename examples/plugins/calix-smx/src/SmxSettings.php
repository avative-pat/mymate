<?php

namespace Examples\CalixSmx;

use App\Plugins\PluginConfig;
use InvalidArgumentException;

/**
 * Operator-editable connection to a Calix SMx northbound API. Secrets are encrypted at rest and
 * never returned — only `*_set` flags. TLS is always verified (no insecure-skip option).
 */
class SmxSettings
{
    /** Swagger basePath; appended when the operator enters only the SMx origin. */
    public const REST_PREFIX = '/rest/v1';

    /** Cheap GET used by the connection test (SMx Northbound API Swagger). */
    public const TEST_PATH = '/config/version';

    public function __construct(private PluginConfig $config) {}

    public static function make(): self
    {
        return new self(PluginConfig::for(CalixSmxPlugin::ID));
    }

    /**
     * NBI root ending in `/rest/v1` (no trailing slash beyond that), or empty when unset.
     * Accepts either `https://host:18443` or `https://host:18443/rest/v1`.
     */
    public function baseUrl(): string
    {
        $url = rtrim((string) $this->config->get('base_url', ''), '/');
        if ($url === '') {
            return '';
        }
        if (! str_ends_with(strtolower($url), self::REST_PREFIX)) {
            $url .= self::REST_PREFIX;
        }

        return $url;
    }

    public function username(): string
    {
        return $this->config->decrypt($this->config->get('username'));
    }

    public function password(): string
    {
        return $this->config->decrypt($this->config->get('password'));
    }

    public function configured(): bool
    {
        return $this->baseUrl() !== '' && $this->username() !== '' && $this->password() !== '';
    }

    /** Absolute URL for the connection-test GET. */
    public function testUrl(): string
    {
        return $this->baseUrl().self::TEST_PATH;
    }

    /** @return array<string, mixed> */
    public function publicView(): array
    {
        return [
            'base_url' => (string) $this->config->get('base_url', ''),
            'username_set' => $this->username() !== '',
            'password_set' => $this->password() !== '',
            'configured' => $this->configured(),
            'test_path' => self::REST_PREFIX.self::TEST_PATH,
        ];
    }

    /**
     * Persist connection settings. Absent username/password keeps the stored secret;
     * an empty string clears it (same write-only pattern as CMR / mail).
     *
     * @param  array<string, mixed>  $input
     */
    public function save(array $input): void
    {
        $existing = $this->config->all();

        if (array_key_exists('base_url', $input)) {
            $base = rtrim((string) $input['base_url'], '/');
            if ($base !== '' && ! str_starts_with(strtolower($base), 'https://')) {
                throw new InvalidArgumentException('SMx URL must use HTTPS (verified TLS).');
            }
            $existing['base_url'] = $base;
        }

        if (array_key_exists('username', $input) && $input['username'] !== null) {
            $existing['username'] = $input['username'] === ''
                ? null
                : $this->config->encrypt((string) $input['username']);
        }

        if (array_key_exists('password', $input) && $input['password'] !== null) {
            $existing['password'] = $input['password'] === ''
                ? null
                : $this->config->encrypt((string) $input['password']);
        }

        $this->config->put($existing);
    }
}
