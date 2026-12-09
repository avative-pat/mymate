<?php

namespace Examples\CalixSmx;

use App\Actions\Devices\ApplyDeviceReachability;
use App\Enums\PollMethod;
use App\Models\Device;
use App\Models\PluginExternalLink;
use App\Support\EngineLog;

/**
 * Ask SMx for each promoted OLT/ONT's status and flip devices.status accordingly.
 * Honours SmxSettings::requireTls via SmxClient. Does not touch SNMP/RouterOS paths.
 */
class PollSmxDeviceStatus
{
    public const PLUGIN_ID = CalixSmxPlugin::ID;

    public function __construct(private SmxClient $client) {}

    /**
     * @return array{checked: int, changed: int, up: int, down: int, error: ?string}
     */
    public function __invoke(): array
    {
        $stats = ['checked' => 0, 'changed' => 0, 'up' => 0, 'down' => 0, 'error' => null];

        $links = PluginExternalLink::query()
            ->where('plugin_id', self::PLUGIN_ID)
            ->whereNotNull('device_id')
            ->get();

        if ($links->isEmpty()) {
            return $stats;
        }

        $deviceIds = $links->pluck('device_id')->map(fn ($id) => (int) $id)->unique()->all();
        $devices = Device::query()
            ->whereIn('id', $deviceIds)
            ->where('poll_method', PollMethod::Smx->value)
            ->where('monitored', true)
            ->get()
            ->keyBy('id');

        if ($devices->isEmpty()) {
            return $stats;
        }

        $oltRows = $this->client->listDevices(0, 500);
        if (! $oltRows['ok']) {
            $stats['error'] = $oltRows['error'];
            EngineLog::warning('calix-smx: status poll list devices failed', ['error' => $oltRows['error']]);

            return $stats;
        }

        /** @var array<string, array<string, mixed>> $oltsByName */
        $oltsByName = [];
        foreach ($oltRows['data'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $oltsByName[$name] = $row;
            }
        }

        /** @var array<string, array<string, array<string, mixed>>> $ontsByOlt */
        $ontsByOlt = [];
        $apply = app(ApplyDeviceReachability::class);

        foreach ($links as $link) {
            $device = $devices->get((int) $link->device_id);
            if ($device === null) {
                continue;
            }

            $kind = strtolower(trim((string) ($link->kind ?? '')));
            $externalId = (string) $link->external_id;
            $reachable = null;

            if ($kind === 'olt' || str_starts_with($externalId, 'olt:')) {
                $name = $this->oltNameFromLink($link);
                $row = $name !== '' ? ($oltsByName[$name] ?? null) : null;
                $reachable = $row === null ? false : $this->oltReachable($row);
            } elseif ($kind === 'ont' || str_starts_with($externalId, 'ont:')) {
                [$oltName, $ontId] = $this->ontCoords($link);
                if ($oltName === '' || $ontId === '') {
                    $reachable = false;
                } else {
                    if (! isset($ontsByOlt[$oltName])) {
                        $ontsByOlt[$oltName] = $this->indexOnts($oltName);
                    }
                    $row = $ontsByOlt[$oltName][$ontId] ?? null;
                    $reachable = $row === null ? false : $this->ontReachable($row);
                }
            } else {
                continue;
            }

            $stats['checked']++;
            if ($reachable) {
                $stats['up']++;
            } else {
                $stats['down']++;
            }
            if ($apply($device, $reachable)) {
                $stats['changed']++;
            }
        }

        return $stats;
    }

    /** @param  array<string, mixed>  $row */
    private function oltReachable(array $row): bool
    {
        $deviceState = strtoupper(trim((string) ($row['deviceState'] ?? '')));
        if ($deviceState === 'UNMANAGED') {
            return false;
        }
        $state = strtoupper(trim((string) ($row['state'] ?? '')));
        if ($state === 'DELETED') {
            return false;
        }
        // MANAGED (and empty deviceState with a non-deleted sync state) counts as up.
        return $deviceState === 'MANAGED' || ($deviceState === '' && $state !== '');
    }

    /** @param  array<string, mixed>  $row */
    private function ontReachable(array $row): bool
    {
        if (filter_var($row['shutdown'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }
        $oper = strtolower(trim((string) ($row['oper-status'] ?? $row['oper_status'] ?? '')));
        if (in_array($oper, ['missing', 'absent', 'offline', 'down', 'disabled', 'not-present', 'not_present'], true)) {
            return false;
        }
        if ($oper === 'present' || $oper === 'up' || $oper === 'online') {
            return true;
        }
        $status = strtolower(trim((string) ($row['status'] ?? '')));
        if (in_array($status, ['confirmed', 'discovered', 'online', 'up'], true)) {
            return true;
        }
        $ontState = strtolower(trim((string) ($row['ont-state'] ?? $row['ont_state'] ?? '')));
        if (in_array($ontState, ['up', 'online', 'present', 'enabled'], true)) {
            return true;
        }

        // Unknown / empty oper-status with no positive signal → treat as down so a gone ONT flips.
        return false;
    }

    private function oltNameFromLink(PluginExternalLink $link): string
    {
        $ext = (string) $link->external_id;
        if (str_starts_with($ext, 'olt:')) {
            return trim(substr($ext, 4));
        }
        $meta = is_array($link->meta) ? $link->meta : [];

        return trim((string) ($meta['olt'] ?? ''));
    }

    /** @return array{0: string, 1: string} */
    private function ontCoords(PluginExternalLink $link): array
    {
        $ext = (string) $link->external_id;
        if (str_starts_with($ext, 'ont:')) {
            $rest = substr($ext, 4);
            $slash = strpos($rest, '/');
            if ($slash !== false) {
                return [trim(substr($rest, 0, $slash)), trim(substr($rest, $slash + 1))];
            }
        }
        $meta = is_array($link->meta) ? $link->meta : [];

        return [
            trim((string) ($meta['olt'] ?? '')),
            trim((string) ($meta['ont_id'] ?? '')),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function indexOnts(string $oltName): array
    {
        $res = $this->client->listOnts($oltName);
        if (! $res['ok']) {
            EngineLog::warning('calix-smx: status poll list onts failed', [
                'olt' => $oltName,
                'error' => $res['error'],
            ]);

            return [];
        }
        $out = [];
        foreach ($res['data'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = $this->ontId($row);
            if ($id !== '') {
                $out[$id] = $row;
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $ont */
    private function ontId(array $ont): string
    {
        foreach (['ont-id', 'ont_id', 'id', 'serial-number', 'serialNumber', 'name'] as $key) {
            $v = trim((string) ($ont[$key] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    }
}
