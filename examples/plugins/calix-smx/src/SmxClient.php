<?php

namespace Examples\CalixSmx;

use App\Support\OutboundHostGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * HTTPS client for the Calix SMx northbound REST API (Basic auth).
 * TLS verification follows {@see SmxSettings::requireTls()} (default on).
 */
class SmxClient
{
    public function __construct(private SmxSettings $settings) {}

    /**
     * Hit Swagger `GET /config/version` (full path `/rest/v1/config/version`) with Basic auth.
     *
     * @return array{ok: bool, error: ?string, http_status: ?int}
     */
    public function testConnection(): array
    {
        return $this->getJson($this->settings->testUrl(), expectList: false);
    }

    /**
     * Swagger `GET /config/device` — managed systems (OLTs / DPUs).
     *
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: list<array<string, mixed>>}
     */
    public function listDevices(int $offset = 0, int $limit = 200): array
    {
        $url = $this->settings->baseUrl().'/config/device?offset='.$offset.'&limit='.$limit;

        return $this->getJson($url, expectList: true);
    }

    /**
     * Swagger `GET /config/device/{device-name}/ont` — ONTs under an OLT.
     *
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: list<array<string, mixed>>}
     */
    public function listOnts(string $deviceName): array
    {
        $url = $this->settings->baseUrl().'/config/device/'.rawurlencode($deviceName).'/ont';

        return $this->getJson($url, expectList: true);
    }

    /**
     * Swagger `GET /fault/alarm` — standing alarms (CRITICAL / MAJOR / MINOR).
     *
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: list<array<string, mixed>>}
     */
    public function listStandingAlarms(int $offset = 0, int $limit = 200, ?string $filter = null): array
    {
        $q = http_build_query(array_filter([
            'standing' => 'true',
            'offset' => $offset,
            'limit' => $limit,
            'filter' => $filter,
        ], static fn ($v) => $v !== null && $v !== ''));

        return $this->getJson($this->settings->baseUrl().'/fault/alarm?'.$q, expectList: true);
    }

    /**
     * Swagger `GET /fault/alarm-count` — coarse standing-alarm totals.
     *
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: array<string, mixed>}
     */
    public function standingAlarmCount(?string $filter = null): array
    {
        $q = $filter !== null && $filter !== '' ? '?'.http_build_query(['filter' => $filter]) : '';

        return $this->getJson($this->settings->baseUrl().'/fault/alarm-count'.$q, expectList: false);
    }

    /**
     * Swagger `PUT /fault/{device-name}/alarm` — standing alarms for one managed system.
     *
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: list<array<string, mixed>>}
     */
    public function standingAlarmsForDevice(string $deviceName): array
    {
        $url = $this->settings->baseUrl().'/fault/'.rawurlencode($deviceName).'/alarm';

        return $this->putJson($url, expectList: true);
    }

    /**
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: list<array<string, mixed>>|array<string, mixed>}
     */
    private function getJson(string $url, bool $expectList): array
    {
        if (! $this->settings->configured()) {
            return ['ok' => false, 'error' => 'Set the SMx base URL, username, and password first.', 'http_status' => null];
        }
        if (! str_starts_with(strtolower($url), 'https://')) {
            return ['ok' => false, 'error' => 'SMx URL must use HTTPS.', 'http_status' => null];
        }

        $target = OutboundHostGuard::inspectUrl($url);
        if ($target->isUnresolved()) {
            return ['ok' => false, 'error' => 'The SMx host name could not be resolved.', 'http_status' => null];
        }
        if (! $target->isSafe()) {
            return ['ok' => false, 'error' => 'The SMx URL is not a safe destination.', 'http_status' => null];
        }

        try {
            $res = $this->http($target)->get($url);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Could not reach SMx: '.$e->getMessage(), 'http_status' => null];
        }

        if ($res->redirect()) {
            return [
                'ok' => false,
                'error' => "SMx answered with a redirect (HTTP {$res->status()}) - enter the address it redirects to.",
                'http_status' => $res->status(),
            ];
        }

        if ($res->status() === 401 || $res->status() === 403) {
            return ['ok' => false, 'error' => 'SMx rejected the username or password.', 'http_status' => $res->status()];
        }

        if (! $res->successful()) {
            return [
                'ok' => false,
                'error' => "SMx returned HTTP {$res->status()}.",
                'http_status' => $res->status(),
            ];
        }

        $json = $res->json();
        if ($expectList) {
            $list = $this->normalizeList($json);

            return ['ok' => true, 'error' => null, 'http_status' => $res->status(), 'data' => $list];
        }

        return ['ok' => true, 'error' => null, 'http_status' => $res->status(), 'data' => is_array($json) ? $json : []];
    }

    private function http(object $target): PendingRequest
    {
        $request = Http::withBasicAuth($this->settings->username(), $this->settings->password())
            ->acceptJson()
            ->timeout(30)
            ->connectTimeout(5)
            ->withoutRedirecting()
            ->withOptions($target->pinned());

        // Opt-out is Calix-plugin only; MyMate UI TLS and other plugins are untouched.
        if (! $this->settings->requireTls()) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeList(mixed $json): array
    {
        if (! is_array($json)) {
            return [];
        }
        // Some SMx endpoints wrap rows; prefer a plain list of objects.
        if ($json !== [] && array_is_list($json)) {
            return array_values(array_filter($json, 'is_array'));
        }
        foreach (['data', 'items', 'devices', 'onts', 'alarms', 'content'] as $key) {
            if (isset($json[$key]) && is_array($json[$key]) && array_is_list($json[$key])) {
                return array_values(array_filter($json[$key], 'is_array'));
            }
        }

        // Single object → one-element list.
        return [$json];
    }

    /**
     * @return array{ok: bool, error: ?string, http_status: ?int, data?: list<array<string, mixed>>|array<string, mixed>}
     */
    private function putJson(string $url, bool $expectList): array
    {
        if (! $this->settings->configured()) {
            return ['ok' => false, 'error' => 'Set the SMx base URL, username, and password first.', 'http_status' => null];
        }
        if (! str_starts_with(strtolower($url), 'https://')) {
            return ['ok' => false, 'error' => 'SMx URL must use HTTPS.', 'http_status' => null];
        }

        $target = OutboundHostGuard::inspectUrl($url);
        if ($target->isUnresolved()) {
            return ['ok' => false, 'error' => 'The SMx host name could not be resolved.', 'http_status' => null];
        }
        if (! $target->isSafe()) {
            return ['ok' => false, 'error' => 'The SMx URL is not a safe destination.', 'http_status' => null];
        }

        try {
            $res = $this->http($target)->put($url);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Could not reach SMx: '.$e->getMessage(), 'http_status' => null];
        }

        if ($res->redirect()) {
            return [
                'ok' => false,
                'error' => "SMx answered with a redirect (HTTP {$res->status()}) - enter the address it redirects to.",
                'http_status' => $res->status(),
            ];
        }

        if ($res->status() === 401 || $res->status() === 403) {
            return ['ok' => false, 'error' => 'SMx rejected the username or password.', 'http_status' => $res->status()];
        }

        if (! $res->successful()) {
            return [
                'ok' => false,
                'error' => "SMx returned HTTP {$res->status()}.",
                'http_status' => $res->status(),
            ];
        }

        $json = $res->json();
        if ($expectList) {
            return ['ok' => true, 'error' => null, 'http_status' => $res->status(), 'data' => $this->normalizeList($json)];
        }

        return ['ok' => true, 'error' => null, 'http_status' => $res->status(), 'data' => is_array($json) ? $json : []];
    }
}
