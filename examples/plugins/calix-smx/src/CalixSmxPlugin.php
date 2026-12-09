<?php

namespace Examples\CalixSmx;

use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesSettings;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;

/**
 * Installable Calix SMx northbound integration. Phase 1: connection settings + HTTPS client test.
 * Inventory sync and alarm polling come later. Loaded only when installed and active.
 */
class CalixSmxPlugin implements Plugin, ContributesCredentials, ContributesUi, ContributesSettings
{
    public const ID = 'calix-smx';

    public function id(): string
    {
        return self::ID;
    }

    public function name(): string
    {
        return 'Calix SMx';
    }

    public function description(): string
    {
        return 'Monitor Calix access gear through an SMx northbound REST API (server-side HTTPS). Configure the connection after activating.';
    }

    public function credentialTypes(): array
    {
        return [
            ['type' => 'smx', 'label' => 'Calix SMx API'],
        ];
    }

    public function uiFeatures(): array
    {
        return [
            ['id' => 'calix-smx.settings', 'label' => 'Calix SMx connection settings'],
        ];
    }

    public function settingsFields(): array
    {
        return [
            [
                'key' => 'base_url',
                'label' => 'SMx base URL',
                'type' => 'url',
                'required' => true,
                'placeholder' => 'https://smx.example.com:18443',
                'help' => 'HTTPS origin or full /rest/v1 root. TLS is always verified.',
            ],
            [
                'key' => 'username',
                'label' => 'Username',
                'type' => 'text',
                'secret' => true,
                'required' => true,
            ],
            [
                'key' => 'password',
                'label' => 'Password',
                'type' => 'password',
                'secret' => true,
                'required' => true,
            ],
        ];
    }

    public function settingsView(): array
    {
        return SmxSettings::make()->publicView();
    }

    public function saveSettings(array $input): void
    {
        SmxSettings::make()->save($input);
    }

    public function testSettings(): ?array
    {
        $result = (new SmxClient(SmxSettings::make()))->testConnection();

        return [
            'ok' => $result['ok'],
            'error' => $result['error'],
        ];
    }
}
