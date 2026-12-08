<?php

namespace MyMate\Plugins\Noop;

use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesLoopTicks;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;

/**
 * Built-in proof plugin for the Phase 0 registry. When enabled it exposes a single UI feature
 * flag and increments an in-process tick counter from the poll loop; it never touches devices,
 * discovery, credentials, or poll drivers. Safe to leave installed; defaults to off.
 */
class NoopPlugin implements Plugin, ContributesCredentials, ContributesLoopTicks, ContributesUi
{
    public const ID = 'noop';

    /** @var int Ticks observed while enabled (process-local; for tests / introspection). */
    private static int $ticks = 0;

    public function id(): string
    {
        return self::ID;
    }

    public function name(): string
    {
        return 'No-op (plugin self-test)';
    }

    public function description(): string
    {
        return 'Proves the plugin registry can enable and disable a plugin without affecting poll or discovery. Leave this off in production.';
    }

    public function credentialTypes(): array
    {
        return [];
    }

    public function uiFeatures(): array
    {
        return [
            ['id' => 'noop.self-test', 'label' => 'No-op self-test marker'],
        ];
    }

    public function onLoopTick(): void
    {
        self::$ticks++;
    }

    public static function ticks(): int
    {
        return self::$ticks;
    }

    public static function resetTicks(): void
    {
        self::$ticks = 0;
    }
}
