<?php

namespace Examples\CalixSmx;

use App\Models\Device;
use App\Models\PluginExternalLink;
use App\Support\EngineLog;

/**
 * Pull SMx standing alarms onto linked devices (plugin_external_links.meta) for the device
 * panel and DeviceDown policies. Does not flip devices.status — ping stays authoritative for
 * reachability; CRITICAL alarms contribute DeviceDown via ContributesDeviceDownSignals.
 */
class PollSmxAlarms
{
    public const PLUGIN_ID = CalixSmxPlugin::ID;

    /** Meta keys owned by this poller (inventory sync must preserve them). */
    public const META_KEYS = [
        'alarms',
        'alarm_count',
        'alarm_counts',
        'fleet_alarm_counts',
        'highest_severity',
        'alarm_status',
        'alarms_polled_at',
    ];

    public function __construct(private SmxClient $client) {}

    /**
     * @return array{alarms: int, devices: int, critical: int, error: ?string}
     */
    public function __invoke(): array
    {
        $stats = ['alarms' => 0, 'devices' => 0, 'critical' => 0, 'error' => null];

        $rows = $this->fetchAllStanding();
        if ($rows['error'] !== null) {
            $stats['error'] = $rows['error'];
            EngineLog::warning('calix-smx: standing alarms failed', ['error' => $rows['error']]);

            return $stats;
        }

        $alarms = $rows['alarms'];
        $stats['alarms'] = count($alarms);

        $countPayload = $this->client->standingAlarmCount();
        $fleetCounts = $countPayload['ok'] ? $this->normalizeCounts($countPayload['data'] ?? []) : null;

        /** @var array<string, list<array<string, mixed>>> $byDeviceName */
        $byDeviceName = [];
        foreach ($alarms as $alarm) {
            $name = $this->deviceName($alarm);
            if ($name === '') {
                continue;
            }
            $byDeviceName[$name][] = $alarm;
        }

        $links = PluginExternalLink::query()
            ->where('plugin_id', self::PLUGIN_ID)
            ->whereNotNull('device_id')
            ->get();

        foreach ($links as $link) {
            $matched = $this->alarmsForLink($link, $byDeviceName);
            $summary = $this->summarize($matched, $fleetCounts);
            $meta = is_array($link->meta) ? $link->meta : [];
            foreach (self::META_KEYS as $key) {
                unset($meta[$key]);
            }
            $link->meta = array_merge($meta, $summary);
            $link->save();
            $stats['devices']++;
            if (($summary['highest_severity'] ?? null) === 'CRITICAL') {
                $stats['critical']++;
            }
        }

        return $stats;
    }

    /**
     * DeviceDown messages for linked devices that currently have a CRITICAL standing alarm.
     *
     * @return array<int, string>
     */
    public static function criticalDownSignals(): array
    {
        $out = [];
        $links = PluginExternalLink::query()
            ->where('plugin_id', self::PLUGIN_ID)
            ->whereNotNull('device_id')
            ->get();

        if ($links->isEmpty()) {
            return [];
        }

        $devices = Device::query()
            ->whereIn('id', $links->pluck('device_id')->all())
            ->get(['id', 'name', 'mgmt_ip'])
            ->keyBy('id');

        foreach ($links as $link) {
            $meta = is_array($link->meta) ? $link->meta : [];
            if (($meta['highest_severity'] ?? null) !== 'CRITICAL') {
                continue;
            }
            $device = $devices->get($link->device_id);
            if ($device === null) {
                continue;
            }
            $count = (int) ($meta['alarm_count'] ?? 0);
            $label = trim($device->name.($device->mgmt_ip ? " ({$device->mgmt_ip})" : ''));
            $out[(int) $link->device_id] = "SMx CRITICAL standing alarm on {$label}"
                .($count > 0 ? " ({$count} standing)." : '.');
        }

        return $out;
    }

    /**
     * @return array{alarms: list<array<string, mixed>>, error: ?string}
     */
    private function fetchAllStanding(): array
    {
        $all = [];
        $offset = 0;
        $limit = 200;
        for ($page = 0; $page < 25; $page++) {
            $res = $this->client->listStandingAlarms($offset, $limit);
            if (! $res['ok']) {
                return ['alarms' => [], 'error' => $res['error']];
            }
            $batch = $res['data'] ?? [];
            foreach ($batch as $row) {
                if (is_array($row)) {
                    $all[] = $row;
                }
            }
            if (count($batch) < $limit) {
                break;
            }
            $offset += $limit;
        }

        return ['alarms' => $all, 'error' => null];
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $byDeviceName
     * @return list<array<string, mixed>>
     */
    private function alarmsForLink(PluginExternalLink $link, array $byDeviceName): array
    {
        $smxName = $this->smxNameFromExternalId((string) $link->external_id);
        if ($smxName === '') {
            return [];
        }

        // OLT link: external_id olt:NAME — alarms keyed by NAME.
        // ONT link: ont:OLT/ID — prefer ONT-scoped rows; fall back to none (OLT alarms stay on OLT).
        if ($link->kind === 'ont' || str_starts_with((string) $link->external_id, 'ont:')) {
            $olt = $this->oltNameFromOntExternalId((string) $link->external_id);
            $ontId = $this->ontIdFromExternalId((string) $link->external_id);
            $pool = $byDeviceName[$olt] ?? $byDeviceName[$smxName] ?? [];

            return array_values(array_filter($pool, function (array $alarm) use ($ontId, $smxName): bool {
                if ($ontId !== '' && $this->alarmMentionsOnt($alarm, $ontId)) {
                    return true;
                }
                // Some SMx builds put the ONT id in device-name.
                return $this->deviceName($alarm) === $smxName;
            }));
        }

        return $byDeviceName[$smxName] ?? [];
    }

    /**
     * @param  list<array<string, mixed>>  $alarms
     * @param  array<string, int>|null  $fleetCounts
     * @return array<string, mixed>
     */
    private function summarize(array $alarms, ?array $fleetCounts): array
    {
        $counts = ['CRITICAL' => 0, 'MAJOR' => 0, 'MINOR' => 0];
        $normalized = [];
        foreach ($alarms as $alarm) {
            $sev = $this->severity($alarm);
            if (isset($counts[$sev])) {
                $counts[$sev]++;
            }
            $normalized[] = [
                'severity' => $sev,
                'device_name' => $this->deviceName($alarm),
                'description' => $this->description($alarm),
                'condition' => $this->str($alarm['condition-type'] ?? $alarm['conditionType'] ?? $alarm['alarm'] ?? null),
                'time' => $alarm['time'] ?? $alarm['alarm-time'] ?? $alarm['receive-time'] ?? null,
            ];
        }

        // Cap what we store / ship to the SPA.
        usort($normalized, static function (array $a, array $b): int {
            $rank = ['CRITICAL' => 0, 'MAJOR' => 1, 'MINOR' => 2];

            return ($rank[$a['severity']] ?? 9) <=> ($rank[$b['severity']] ?? 9);
        });
        $normalized = array_slice($normalized, 0, 25);

        $highest = null;
        foreach (['CRITICAL', 'MAJOR', 'MINOR'] as $sev) {
            if ($counts[$sev] > 0) {
                $highest = $sev;
                break;
            }
        }

        $status = match ($highest) {
            'CRITICAL' => 'critical',
            'MAJOR' => 'major',
            'MINOR' => 'minor',
            default => 'clear',
        };

        return [
            'alarms' => $normalized,
            'alarm_count' => array_sum($counts),
            'alarm_counts' => $counts,
            'highest_severity' => $highest,
            'alarm_status' => $status,
            'alarms_polled_at' => now()->toIso8601String(),
            // Fleet-wide coarse totals from GET /fault/alarm-count (informational).
            'fleet_alarm_counts' => $fleetCounts,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>|null
     */
    private function normalizeCounts(array $data): ?array
    {
        $out = ['CRITICAL' => 0, 'MAJOR' => 0, 'MINOR' => 0];
        $found = false;
        foreach ($data as $key => $value) {
            $sev = strtoupper((string) $key);
            if (isset($out[$sev]) && is_numeric($value)) {
                $out[$sev] = (int) $value;
                $found = true;
            }
        }
        // Nested shapes: { counts: { CRITICAL: n } } / { severity: ... }
        foreach (['counts', 'alarm-count', 'alarmCount', 'severity'] as $nest) {
            if (! isset($data[$nest]) || ! is_array($data[$nest])) {
                continue;
            }
            foreach ($data[$nest] as $key => $value) {
                $sev = strtoupper((string) $key);
                if (isset($out[$sev]) && is_numeric($value)) {
                    $out[$sev] = (int) $value;
                    $found = true;
                }
            }
        }

        return $found ? $out : null;
    }

    /** @param  array<string, mixed>  $alarm */
    private function deviceName(array $alarm): string
    {
        foreach (['device-name', 'deviceName', 'hostname', 'device', 'name'] as $key) {
            $v = trim((string) ($alarm[$key] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    }

    /** @param  array<string, mixed>  $alarm */
    private function severity(array $alarm): string
    {
        $raw = strtoupper(trim((string) ($alarm['severity'] ?? $alarm['alarm-severity'] ?? $alarm['alarmSeverity'] ?? '')));
        if (in_array($raw, ['CRITICAL', 'MAJOR', 'MINOR'], true)) {
            return $raw;
        }

        return 'MINOR';
    }

    /** @param  array<string, mixed>  $alarm */
    private function description(array $alarm): ?string
    {
        return $this->str(
            $alarm['description'] ?? $alarm['condition-type'] ?? $alarm['conditionType'] ?? $alarm['message'] ?? $alarm['alarm'] ?? null,
            240,
        );
    }

    /** @param  array<string, mixed>  $alarm */
    private function alarmMentionsOnt(array $alarm, string $ontId): bool
    {
        $hay = strtolower(json_encode($alarm) ?: '');
        $needle = strtolower($ontId);
        if ($needle === '' || ! str_contains($hay, $needle)) {
            return false;
        }
        foreach (['ont-id', 'ont_id', 'ontId', 'ont'] as $key) {
            if (isset($alarm[$key]) && trim((string) $alarm[$key]) === $ontId) {
                return true;
            }
        }

        // Description / condition often embeds "ONT 1" / "ont-id=1".
        return (bool) preg_match('/\bont(?:-id)?[\s:=#-]*'.preg_quote($needle, '/').'\b/i', $hay);
    }

    private function smxNameFromExternalId(string $externalId): string
    {
        if (str_starts_with($externalId, 'olt:')) {
            return substr($externalId, 4);
        }
        if (str_starts_with($externalId, 'ont:')) {
            return substr($externalId, 4);
        }

        return $externalId;
    }

    private function oltNameFromOntExternalId(string $externalId): string
    {
        if (! str_starts_with($externalId, 'ont:')) {
            return '';
        }
        $rest = substr($externalId, 4);
        $pos = strpos($rest, '/');

        return $pos === false ? $rest : substr($rest, 0, $pos);
    }

    private function ontIdFromExternalId(string $externalId): string
    {
        if (! str_starts_with($externalId, 'ont:')) {
            return '';
        }
        $rest = substr($externalId, 4);
        $pos = strrpos($rest, '/');

        return $pos === false ? '' : substr($rest, $pos + 1);
    }

    private function str(mixed $raw, ?int $max = null): ?string
    {
        if ($raw === null) {
            return null;
        }
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }
        if ($max !== null) {
            $s = substr($s, 0, $max);
        }

        return $s;
    }
}
