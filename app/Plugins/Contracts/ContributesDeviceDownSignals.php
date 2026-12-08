<?php

namespace App\Plugins\Contracts;

/**
 * Plugins may contribute extra DeviceDown-style signals without forcing device.status.
 * Keys are device ids; values are human messages. EvaluateAlerts merges these into the
 * existing DeviceDown condition so operators keep using stock alert policies.
 */
interface ContributesDeviceDownSignals
{
    /**
     * @return array<int, string> device_id => message
     */
    public function deviceDownSignals(): array;
}
