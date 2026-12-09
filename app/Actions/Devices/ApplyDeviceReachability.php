<?php

namespace App\Actions\Devices;

use App\Actions\Outages\RecordOutage;
use App\Enums\DeviceStatus;
use App\Events\DeviceStatusChanged;
use App\Models\Device;
use App\Support\LiveBroadcast;

/**
 * Apply an up/down reachability decision to a device (outage window + live broadcast).
 * Shared by fping and plugin status polls so flap handling stays consistent at the edges
 * that already decided reachable vs not.
 */
class ApplyDeviceReachability
{
    public function __construct(private RecordOutage $outages) {}

    /** @return bool true when devices.status changed */
    public function __invoke(Device $device, bool $reachable): bool
    {
        $newStatus = $reachable ? DeviceStatus::Up : DeviceStatus::Down;
        if ($device->status === $newStatus) {
            return false;
        }

        $device->status = $newStatus;
        $device->last_change = now();
        if ($reachable) {
            $device->fail_streak = 0;
        }
        $device->save();

        $newStatus === DeviceStatus::Down ? $this->outages->open($device) : $this->outages->close($device);
        LiveBroadcast::send(new DeviceStatusChanged($device));

        return true;
    }
}
