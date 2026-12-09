<?php

namespace App\Services\Polling;

use App\Enums\PollMethod;
use App\Models\Device;

/**
 * Picks the metrics driver for a device by its poll_method - mirrors
 * ThroughputDriverFactory. Ping-only devices have no metrics source.
 */
class DeviceMetricsDriverFactory
{
    public function __construct(
        private SnmpDeviceMetricsDriver $snmp,
        private RouterOsDeviceMetricsDriver $routerOs,
    ) {}

    public function for(Device $device): DeviceMetricsDriver
    {
        return match ($device->poll_method) {
            PollMethod::Snmp => $this->snmp,
            PollMethod::RouterOs => $this->routerOs,
            PollMethod::None, PollMethod::Smx => throw new \InvalidArgumentException(
                "Device {$device->id} (poll_method={$device->poll_method->value}) has no metrics driver.",
            ),
        };
    }
}
