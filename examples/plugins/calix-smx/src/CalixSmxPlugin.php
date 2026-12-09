<?php

namespace Examples\CalixSmx;

use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesDeviceDownSignals;
use App\Plugins\Contracts\ContributesDeviceTypes;
use App\Plugins\Contracts\ContributesLoopTicks;
use App\Plugins\Contracts\ContributesPollMethods;
use App\Plugins\Contracts\ContributesSettings;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;
use App\Support\EngineLog;

/**
 * Installable Calix SMx northbound integration.
 * Phase 1: connection settings + HTTPS client test.
 * Phase 2: inventory sync into DiscoveryCandidate (never auto-promote).
 * Phase 3: standing-alarm poll onto DeviceDown policies + device panel.
 * Phase 4: SMx poll method — promote sets poll_method=smx; status from SMx not fping.
 */
class CalixSmxPlugin implements Plugin, ContributesCredentials, ContributesDeviceTypes, ContributesPollMethods, ContributesUi, ContributesSettings, ContributesLoopTicks, ContributesDeviceDownSignals
{
    public const ID = 'calix-smx';

    private static int $ticksSinceInventory = 0;

    private static int $ticksSinceAlarms = 0;

    private static int $ticksSinceStatus = 0;

    /** Inventory about once per minute at a 5s loop cadence. */
    private const INVENTORY_EVERY_TICKS = 12;

    /** Standing alarms about every 15s at a 5s loop cadence. */
    private const ALARMS_EVERY_TICKS = 3;

    /** Device status from SMx about every 15s (same cadence as alarms). */
    private const STATUS_EVERY_TICKS = 3;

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

    public function pollMethods(): array
    {
        return [
            ['method' => 'smx', 'label' => 'Calix SMx'],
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
                'help' => 'HTTPS origin or full /rest/v1 root.',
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
            [
                'key' => 'require_tls',
                'label' => 'Require verified TLS',
                'type' => 'boolean',
                'required' => false,
                'help' => 'On by default. Turn off only for lab SMx with a weak or self-signed certificate. Affects this plugin’s SMx client only.',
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

    public function deviceDownSignals(): array
    {
        return PollSmxAlarms::criticalDownSignals();
    }

    public function onLoopTick(): void
    {
        if (! SmxSettings::make()->configured()) {
            return;
        }

        self::$ticksSinceInventory++;
        self::$ticksSinceAlarms++;
        self::$ticksSinceStatus++;

        if (self::$ticksSinceStatus >= self::STATUS_EVERY_TICKS) {
            self::$ticksSinceStatus = 0;
            try {
                $stats = (new PollSmxDeviceStatus(new SmxClient(SmxSettings::make())))();
                if ($stats['error']) {
                    EngineLog::warning('calix-smx: status poll error', $stats);
                }
            } catch (\Throwable $e) {
                EngineLog::warning('calix-smx: status poll failed', ['error' => $e->getMessage()]);
            }
        }

        if (self::$ticksSinceAlarms >= self::ALARMS_EVERY_TICKS) {
            self::$ticksSinceAlarms = 0;
            try {
                $stats = (new PollSmxAlarms(new SmxClient(SmxSettings::make())))();
                if ($stats['error']) {
                    EngineLog::warning('calix-smx: alarm poll error', $stats);
                }
            } catch (\Throwable $e) {
                EngineLog::warning('calix-smx: alarm poll failed', ['error' => $e->getMessage()]);
            }
        }

        if (self::$ticksSinceInventory >= self::INVENTORY_EVERY_TICKS) {
            self::$ticksSinceInventory = 0;
            try {
                $stats = (new SyncSmxInventory(new SmxClient(SmxSettings::make())))();
                if ($stats['error']) {
                    EngineLog::warning('calix-smx: inventory sync error', $stats);
                }
            } catch (\Throwable $e) {
                EngineLog::warning('calix-smx: inventory sync failed', ['error' => $e->getMessage()]);
            }
        }
    }

    /** @internal tests */
    public static function resetSyncCounter(): void
    {
        self::$ticksSinceInventory = self::INVENTORY_EVERY_TICKS;
        self::$ticksSinceAlarms = self::ALARMS_EVERY_TICKS;
        self::$ticksSinceStatus = self::STATUS_EVERY_TICKS;
    }
}
