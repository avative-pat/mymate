<?php

namespace Examples\CalixSmx;

use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesDeviceTypes;
use App\Plugins\Contracts\ContributesLoopTicks;
use App\Plugins\Contracts\ContributesSettings;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;
use App\Support\EngineLog;

/**
 * Installable Calix SMx northbound integration.
 * Phase 1: connection settings + HTTPS client test.
 * Phase 2: inventory sync into DiscoveryCandidate (never auto-promote).
 */
class CalixSmxPlugin implements Plugin, ContributesCredentials, ContributesDeviceTypes, ContributesUi, ContributesSettings, ContributesLoopTicks
{
    public const ID = 'calix-smx';

    private static int $ticksSinceSync = 0;

    /** Run inventory about once per minute at a 5s loop cadence. */
    private const SYNC_EVERY_TICKS = 12;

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

    public function deviceTypes(): array
    {
        return [
            ['type' => 'olt', 'label' => 'OLT', 'abbr' => 'OLT'],
            ['type' => 'ont', 'label' => 'ONT', 'abbr' => 'ONT'],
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

    public function onLoopTick(): void
    {
        if (! SmxSettings::make()->configured()) {
            return;
        }
        self::$ticksSinceSync++;
        if (self::$ticksSinceSync < self::SYNC_EVERY_TICKS) {
            return;
        }
        self::$ticksSinceSync = 0;

        try {
            $stats = (new SyncSmxInventory(new SmxClient(SmxSettings::make())))();
            if ($stats['error']) {
                EngineLog::warning('calix-smx: inventory sync error', $stats);
            }
        } catch (\Throwable $e) {
            EngineLog::warning('calix-smx: inventory sync failed', ['error' => $e->getMessage()]);
        }
    }

    /** @internal tests */
    public static function resetSyncCounter(): void
    {
        self::$ticksSinceSync = self::SYNC_EVERY_TICKS;
    }
}
