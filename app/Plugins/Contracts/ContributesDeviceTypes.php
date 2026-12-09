<?php

namespace App\Plugins\Contracts;

/**
 * Plugins may register extra device types (beyond the core DeviceType enum) while active.
 * Types disappear from pickers/validation when the plugin is inactive; devices that already
 * store the value keep it and the UI degrades the label.
 */
interface ContributesDeviceTypes
{
    /**
     * @return list<array{type: string, label: string, abbr?: string}>
     */
    public function deviceTypes(): array;
}
