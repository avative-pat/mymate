<?php

namespace Examples\Noop;

use App\Plugins\Contracts\ContributesCredentials;
use App\Plugins\Contracts\ContributesDeviceTypes;
use App\Plugins\Contracts\ContributesLoopTicks;
use App\Plugins\Contracts\ContributesUi;
use App\Plugins\Contracts\Plugin;

/**
 * Example installable plugin (see examples/plugins/noop). Used in automated tests via
 * PluginInstaller::installDirectory — never auto-loaded from the MyMate repo.
 */
class NoopPlugin implements Plugin, ContributesCredentials, ContributesDeviceTypes, ContributesLoopTicks, ContributesUi
{
    public const ID = 'noop';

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
        return 'Example installable plugin for tests. Leave inactive in production.';
    }

    public function credentialTypes(): array
    {
        return [];
    }

    public function deviceTypes(): array
    {
        return [
            ['type' => 'noop-box', 'label' => 'No-op box', 'abbr' => 'NOP'],
        ];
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
