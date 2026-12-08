<?php

namespace Examples\CalixSmx;

use App\Enums\DiscoveryStatus;
use App\Models\DiscoveryCandidate;
use App\Models\PluginExternalLink;
use App\Support\EngineLog;

/**
 * Pull SMx-managed OLTs (GET /config/device) and their ONTs into the discovery review queue.
 * Never creates Device rows — operators promote through the existing flow (poll_method none).
 */
class SyncSmxInventory
{
    public const PLUGIN_ID = CalixSmxPlugin::ID;

    public function __construct(private SmxClient $client) {}

    /** @return array{olts: int, onts: int, candidates: int, devices: int, error: ?string} */
    public function __invoke(): array
    {
        $stats = ['olts' => 0, 'onts' => 0, 'candidates' => 0, 'devices' => 0, 'error' => null];

        $devices = $this->client->listDevices(0, 500);
        if (! $devices['ok']) {
            $stats['error'] = $devices['error'];
            EngineLog::warning('calix-smx: inventory list devices failed', ['error' => $devices['error']]);

            return $stats;
        }

        foreach ($devices['data'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $stats['olts']++;
            $ip = $this->ip($row['address'] ?? $row['DeviceAddress'] ?? null);
            if ($ip === null) {
                continue; // nothing to place on the map / ping until SMx has an address
            }
            $result = $this->upsert(
                externalId: 'olt:'.$name,
                kind: 'olt',
                parent: null,
                ip: $ip,
                sysname: $name,
                mac: $this->str($row['systemMacAddress'] ?? null, 32),
                board: $this->str($row['model'] ?? $row['type'] ?? null),
                meta: [
                    'serial' => $this->str($row['serialNumber'] ?? null),
                    'region' => is_scalar($row['region'] ?? null) ? (string) $row['region'] : null,
                    'state' => $this->str($row['deviceState'] ?? $row['state'] ?? null),
                ],
            );
            $stats[$result]++;

            $onts = $this->client->listOnts($name);
            if (! $onts['ok']) {
                EngineLog::warning('calix-smx: list onts failed', ['olt' => $name, 'error' => $onts['error']]);

                continue;
            }
            foreach ($onts['data'] ?? [] as $ont) {
                if (! is_array($ont)) {
                    continue;
                }
                $ontId = $this->ontId($ont);
                if ($ontId === '') {
                    continue;
                }
                $stats['onts']++;
                // ONTs often lack a management IP; reuse the OLT address (unique via plugin_external_id).
                $ontIp = $this->ip($ont['ip'] ?? $ont['ipAddress'] ?? $ont['address'] ?? null) ?? $ip;
                $result = $this->upsert(
                    externalId: 'ont:'.$name.'/'.$ontId,
                    kind: 'ont',
                    parent: 'olt:'.$name,
                    ip: $ontIp,
                    sysname: $this->str($ont['name'] ?? $ont['ont-id'] ?? $ontId) ?: ($name.'/'.$ontId),
                    mac: $this->str($ont['mac'] ?? $ont['serial-number'] ?? $ont['serialNumber'] ?? null, 64),
                    board: $this->str($ont['model'] ?? $ont['type'] ?? 'ONT'),
                    meta: [
                        'olt' => $name,
                        'ont_id' => $ontId,
                    ],
                );
                $stats[$result]++;
            }
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return 'candidates'|'devices'
     */
    private function upsert(
        string $externalId,
        string $kind,
        ?string $parent,
        string $ip,
        string $sysname,
        ?string $mac,
        ?string $board,
        array $meta,
    ): string {
        $link = PluginExternalLink::query()->firstOrNew([
            'plugin_id' => self::PLUGIN_ID,
            'external_id' => $externalId,
        ]);
        $link->kind = $kind;
        $link->parent_external_id = $parent;
        // Preserve alarm poller fields so inventory ticks don't wipe standing-alarm state.
        $existing = is_array($link->meta) ? $link->meta : [];
        $preserved = array_intersect_key($existing, array_flip(PollSmxAlarms::META_KEYS));
        $link->meta = array_merge($preserved, $meta);

        if ($link->device_id) {
            $link->save();

            return 'devices';
        }

        $candidate = null;
        if ($link->discovery_candidate_id) {
            $candidate = DiscoveryCandidate::query()->find($link->discovery_candidate_id);
        }
        if ($candidate === null) {
            $candidate = DiscoveryCandidate::query()->firstOrNew(['plugin_external_id' => self::PLUGIN_ID.':'.$externalId]);
        }

        if ($candidate->status === DiscoveryStatus::Approved && $link->device_id === null) {
            // Device was deleted after promote — re-offer.
            $candidate->status = DiscoveryStatus::New;
        }

        $candidate->fill([
            'source' => DiscoveryCandidate::SOURCE_SMX,
            'plugin_external_id' => self::PLUGIN_ID.':'.$externalId,
            'ip' => $ip,
            'agent_id' => null,
            'sysname' => $sysname,
            'mac' => $mac,
            'board' => $board,
            'detected_method' => null,
            'matched_credential_id' => null,
            'first_seen' => $candidate->first_seen ?? now(),
            'last_seen' => now(),
        ]);
        if ($candidate->status !== DiscoveryStatus::Ignored) {
            // Keep ignored suppressed; otherwise ensure it's reviewable.
            if ($candidate->status !== DiscoveryStatus::Approved) {
                $candidate->status = DiscoveryStatus::New;
            }
        }
        $candidate->save();

        $link->discovery_candidate_id = $candidate->id;
        $link->save();

        return 'candidates';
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

    private function ip(mixed $raw): ?string
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '' || filter_var($s, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return $s;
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
