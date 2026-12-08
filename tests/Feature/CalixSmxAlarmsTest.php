<?php

namespace Tests\Feature;

use App\Actions\Alerts\EvaluateAlerts;
use App\Enums\AlertCondition;
use App\Enums\DeviceStatus;
use App\Enums\PollMethod;
use App\Models\AlertEvent;
use App\Models\AlertPolicy;
use App\Models\AlertTransport;
use App\Models\Device;
use App\Models\DiscoveryCandidate;
use App\Models\PluginExternalLink;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use Examples\CalixSmx\CalixSmxPlugin;
use Examples\CalixSmx\PollSmxAlarms;
use Examples\CalixSmx\SmxClient;
use Examples\CalixSmx\SmxSettings;
use Examples\CalixSmx\SyncSmxInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalixSmxAlarmsTest extends TestCase
{
    use RefreshDatabase;

    private const PLUGIN_ID = 'calix-smx';

    protected function setUp(): void
    {
        parent::setUp();
        $path = storage_path('app/plugins/'.self::PLUGIN_ID);
        if (is_dir($path)) {
            File::deleteDirectory($path);
        }
    }

    /** Laravel merges Http::fake() stubs — swap a fresh factory when a test needs a clean slate. */
    private function fakeHttp(callable $callback): void
    {
        Http::swap(new HttpFactory);
        Http::fake($callback);
    }

    private function installAndActivate(): void
    {
        $installer = app(PluginInstaller::class);
        if (\App\Models\InstalledPlugin::query()->whereKey(self::PLUGIN_ID)->exists()) {
            $installer->uninstall(self::PLUGIN_ID);
        }
        $installer->installDirectory(base_path('examples/plugins/calix-smx'));
        $installer->setActive(self::PLUGIN_ID, true);
        $this->assertNotNull(app(PluginManager::class)->getActive(self::PLUGIN_ID));
    }

    private function configure(): void
    {
        SmxSettings::make()->save([
            'base_url' => 'https://smx.example.com:18443',
            'username' => 'api',
            'password' => 'secret',
        ]);
    }

    private function promoteOlt(string $name, string $ip): Device
    {
        $this->fakeHttp(function (\Illuminate\Http\Client\Request $request) use ($name, $ip) {
            $url = $request->url();
            if (str_contains($url, '/config/device/'.$name.'/ont')) {
                return Http::response([], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    ['name' => $name, 'address' => $ip, 'model' => 'E7-2'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $stats = (new SyncSmxInventory(new SmxClient(SmxSettings::make())))();
        $this->assertNull($stats['error'], $stats['error'] ?? '');

        $candidate = DiscoveryCandidate::query()
            ->where('plugin_external_id', 'calix-smx:olt:'.$name)
            ->firstOrFail();
        $res = $this->postJson('/api/discovery-candidates/'.$candidate->id.'/approve');
        $res->assertCreated();

        return Device::query()->findOrFail($res->json('data.id'));
    }

    public function test_standing_alarms_update_device_panel_and_fire_device_down_policy(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        $this->configure();

        $device = $this->promoteOlt('olt-alarms', '198.51.100.40');
        $this->assertSame(PollMethod::None, $device->poll_method);
        // Reachable via ping — SMx CRITICAL must still drive DeviceDown without flipping status.
        $device->forceFill(['status' => DeviceStatus::Up])->save();

        $this->fakeHttp(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/fault/alarm-count')) {
                return Http::response(['CRITICAL' => 1, 'MAJOR' => 0, 'MINOR' => 1], 200);
            }
            if (str_contains($url, '/fault/alarm')) {
                return Http::response([
                    [
                        'device-name' => 'olt-alarms',
                        'severity' => 'CRITICAL',
                        'description' => 'Card failure',
                        'condition-type' => 'eqpt',
                    ],
                    [
                        'device-name' => 'olt-alarms',
                        'severity' => 'MINOR',
                        'description' => 'Threshold crossed',
                    ],
                    [
                        'device-name' => 'other-olt',
                        'severity' => 'MAJOR',
                        'description' => 'Unlinked gear',
                    ],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $stats = (new PollSmxAlarms(new SmxClient(SmxSettings::make())))();
        $this->assertNull($stats['error'], $stats['error'] ?? '');
        $this->assertSame(3, $stats['alarms']);
        $this->assertSame(1, $stats['critical']);

        $link = PluginExternalLink::query()->where('external_id', 'olt:olt-alarms')->firstOrFail();
        $this->assertSame('CRITICAL', $link->meta['highest_severity']);
        $this->assertSame(2, $link->meta['alarm_count']);
        $this->assertSame('critical', $link->meta['alarm_status']);

        $this->getJson('/api/devices/'.$device->id)
            ->assertOk()
            ->assertJsonPath('data.smx.alarm_status', 'critical')
            ->assertJsonPath('data.smx.highest_severity', 'CRITICAL')
            ->assertJsonPath('data.smx.alarm_count', 2)
            ->assertJsonPath('data.smx.alarms.0.description', 'Card failure');

        $device->refresh();
        $this->assertSame(DeviceStatus::Up, $device->status);

        // Alert transports post webhooks — allow any outbound HTTP from SendAlert.
        $this->fakeHttp(fn () => Http::response(['ok' => true], 200));

        $transport = AlertTransport::factory()->create();
        $policy = AlertPolicy::factory()->create(['condition' => AlertCondition::DeviceDown]);
        $policy->transports()->attach($transport);

        app(EvaluateAlerts::class)();
        $this->assertDatabaseHas('alert_events', [
            'alert_policy_id' => $policy->id,
            'dedupe_key' => 'device:'.$device->id,
            'status' => 'firing',
        ]);
        $this->assertStringContainsString('SMx CRITICAL', AlertEvent::firstOrFail()->message);
    }

    public function test_cleared_alarms_resolve_device_down_and_inactive_plugin_is_silent(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        $this->configure();

        $device = $this->promoteOlt('olt-clear', '198.51.100.41');
        $device->forceFill(['status' => DeviceStatus::Up])->save();

        $this->fakeHttp(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/fault/alarm-count')) {
                return Http::response(['CRITICAL' => 1], 200);
            }
            if (str_contains($url, '/fault/alarm')) {
                return Http::response([
                    ['device-name' => 'olt-clear', 'severity' => 'CRITICAL', 'description' => 'Down'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });
        (new PollSmxAlarms(new SmxClient(SmxSettings::make())))();

        $this->fakeHttp(fn () => Http::response(['ok' => true], 200));
        $transport = AlertTransport::factory()->create();
        $policy = AlertPolicy::factory()->create(['condition' => AlertCondition::DeviceDown]);
        $policy->transports()->attach($transport);
        app(EvaluateAlerts::class)();
        $this->assertSame('firing', AlertEvent::firstOrFail()->status);

        $this->fakeHttp(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/fault/alarm-count')) {
                return Http::response(['CRITICAL' => 0], 200);
            }
            if (str_contains($url, '/fault/alarm')) {
                return Http::response([], 200);
            }

            return Http::response(['ok' => true], 200);
        });
        (new PollSmxAlarms(new SmxClient(SmxSettings::make())))();
        app(EvaluateAlerts::class)();
        $this->assertSame('resolved', AlertEvent::firstOrFail()->status);

        app(PluginInstaller::class)->setActive(self::PLUGIN_ID, false);
        app(PluginManager::class)->forget();
        $this->assertSame([], app(PluginManager::class)->deviceDownSignals());
        $this->assertNull(app(PluginManager::class)->getActive(CalixSmxPlugin::ID));
    }

    public function test_inventory_sync_preserves_alarm_meta(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        $this->configure();

        $device = $this->promoteOlt('olt-meta', '198.51.100.42');
        $link = PluginExternalLink::query()->where('external_id', 'olt:olt-meta')->firstOrFail();
        $link->meta = array_merge($link->meta ?? [], [
            'highest_severity' => 'MAJOR',
            'alarm_status' => 'major',
            'alarm_count' => 1,
            'alarms' => [['severity' => 'MAJOR', 'description' => 'Keep me']],
            'alarms_polled_at' => '2026-01-01T00:00:00Z',
        ]);
        $link->save();

        $this->fakeHttp(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/config/device/olt-meta/ont')) {
                return Http::response([], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    ['name' => 'olt-meta', 'address' => '198.51.100.42', 'model' => 'E7-2', 'deviceState' => 'enabled'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        (new SyncSmxInventory(new SmxClient(SmxSettings::make())))();
        $link->refresh();
        $this->assertSame('MAJOR', $link->meta['highest_severity']);
        $this->assertSame('Keep me', $link->meta['alarms'][0]['description']);
        $this->assertSame('enabled', $link->meta['state']);
        $this->assertSame($device->id, $link->device_id);
    }
}
