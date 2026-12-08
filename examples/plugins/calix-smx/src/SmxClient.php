<?php

namespace Examples\CalixSmx;

use App\Support\OutboundHostGuard;
use Illuminate\Support\Facades\Http;

/**
 * Minimal HTTPS client for the Calix SMx northbound REST API (Basic auth, TLS verified).
 * Phase 1 only needs a reachability/auth check; inventory and fault calls come later.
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
        if (! $this->settings->configured()) {
            return ['ok' => false, 'error' => 'Set the SMx base URL, username, and password first.', 'http_status' => null];
        }

        $url = $this->settings->testUrl();
        if (! str_starts_with(strtolower($url), 'https://')) {
            return ['ok' => false, 'error' => 'SMx URL must use HTTPS (verified TLS).', 'http_status' => null];
        }

        $target = OutboundHostGuard::inspectUrl($url);
        if ($target->isUnresolved()) {
            return ['ok' => false, 'error' => 'The SMx host name could not be resolved.', 'http_status' => null];
        }
        if (! $target->isSafe()) {
            return ['ok' => false, 'error' => 'The SMx URL is not a safe destination.', 'http_status' => null];
        }

        try {
            // TLS verify stays on (Laravel HTTP default). Pin DNS; never follow redirects so the
            // Basic auth header cannot leave the checked host.
            $res = Http::withBasicAuth($this->settings->username(), $this->settings->password())
                ->acceptJson()
                ->timeout(15)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions($target->pinned())
                ->get($url);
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

        return ['ok' => true, 'error' => null, 'http_status' => $res->status()];
    }
}
