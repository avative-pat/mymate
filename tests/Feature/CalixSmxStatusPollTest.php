<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\PollMethod;
use App\Models\Device;
use App\Models\PluginExternalLink;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use Examples\CalixSmx\PollSmxDeviceStatus;
use Examples\CalixSmx\SmxClient;
use Examples\CalixSmx\SmxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalixSmxStatusPollTest extends TestCase
{
    use RefreshDatabase;

    private function installAndActivate(): void
    {
        $installer = app(PluginInstaller::class);
        $installer->installDirectory(base_path('examples/plugins/calix-smx'));
        $installer->setActive('calix-smx', true);
        $this->assertNotNull(app(PluginManager::class)->getActive('calix-smx'));
    }

    private function configure(): void
    {
        SmxSettings::make()->save([
            'base_url' => 'https://smx.example.com:18443',
            'username' => 'api',
            'password' => 'secret',
            'require_tls' => true,
        ]);
    }

    public function test_status_poll_sets_olt_and_ont_from_smx_fields(): void
    {
        $this->installAndActivate();
        $this->configure();

        $olt = Device::factory()->create([
            'poll_method' => PollMethod::Smx,
            'status' => DeviceStatus::Unknown,
            'monitored' => true,
            'mgmt_ip' => '198.51.100.10',
        ]);
        $ont = Device::factory()->create([
            'poll_method' => PollMethod::Smx,
            'status' => DeviceStatus::Unknown,
            'monitored' => true,
            'mgmt_ip' => '198.51.100.10',
        ]);

        PluginExternalLink::query()->create([
            'plugin_id' => 'calix-smx',
            'external_id' => 'olt:olt-a',
            'kind' => 'olt',
            'device_id' => $olt->id,
            'meta' => [],
        ]);
        PluginExternalLink::query()->create([
            'plugin_id' => 'calix-smx',
            'external_id' => 'ont:olt-a/1',
            'kind' => 'ont',
            'device_id' => $ont->id,
            'meta' => ['olt' => 'olt-a', 'ont_id' => '1'],
        ]);

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/config/device/olt-a/ont')) {
                return Http::response([
                    ['ont-id' => '1', 'oper-status' => 'present', 'status' => 'Confirmed', 'shutdown' => false],
                    ['ont-id' => '2', 'oper-status' => 'missing', 'status' => 'Confirmed', 'shutdown' => false],
                ], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    ['name' => 'olt-a', 'address' => '198.51.100.10', 'deviceState' => 'MANAGED', 'state' => 'SYNCHRONIZED'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $stats = (new PollSmxDeviceStatus(new SmxClient(SmxSettings::make())))();
        $this->assertNull($stats['error']);
        $this->assertSame(2, $stats['checked']);
        $this->assertSame(2, $stats['up']);

        $this->assertSame(DeviceStatus::Up, $olt->fresh()->status);
        $this->assertSame(DeviceStatus::Up, $ont->fresh()->status);
    }

    public function test_status_poll_marks_unmanaged_olt_and_missing_ont_down(): void
    {
        $this->installAndActivate();
        $this->configure();

        $olt = Device::factory()->create([
            'poll_method' => PollMethod::Smx,
            'status' => DeviceStatus::Up,
            'monitored' => true,
            'mgmt_ip' => '198.51.100.11',
        ]);
        $ont = Device::factory()->create([
            'poll_method' => PollMethod::Smx,
            'status' => DeviceStatus::Up,
            'monitored' => true,
            'mgmt_ip' => '198.51.100.11',
        ]);

        PluginExternalLink::query()->create([
            'plugin_id' => 'calix-smx',
            'external_id' => 'olt:olt-b',
            'kind' => 'olt',
            'device_id' => $olt->id,
            'meta' => [],
        ]);
        PluginExternalLink::query()->create([
            'plugin_id' => 'calix-smx',
            'external_id' => 'ont:olt-b/9',
            'kind' => 'ont',
            'device_id' => $ont->id,
            'meta' => ['olt' => 'olt-b', 'ont_id' => '9'],
        ]);

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/config/device/olt-b/ont')) {
                return Http::response([
                    ['ont-id' => '9', 'oper-status' => 'missing', 'shutdown' => false],
                ], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    ['name' => 'olt-b', 'address' => '198.51.100.11', 'deviceState' => 'UNMANAGED', 'state' => 'CONNECTED'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $stats = (new PollSmxDeviceStatus(new SmxClient(SmxSettings::make())))();
        $this->assertNull($stats['error']);
        $this->assertSame(2, $stats['down']);

        $this->assertSame(DeviceStatus::Down, $olt->fresh()->status);
        $this->assertSame(DeviceStatus::Down, $ont->fresh()->status);
    }

    public function test_inactive_plugin_leaves_smx_poll_method_devices_loadable(): void
    {
        $this->installAndActivate();
        $device = Device::factory()->create([
            'poll_method' => PollMethod::Smx,
            'status' => DeviceStatus::Up,
            'mgmt_ip' => '198.51.100.12',
        ]);

        app(PluginInstaller::class)->setActive('calix-smx', false);
        app(PluginManager::class)->forget();

        $this->actingAsUser();
        $this->getJson('/api/devices/'.$device->id)
            ->assertOk()
            ->assertJsonPath('data.poll_method', 'smx');

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonMissing(['method' => 'smx', 'plugin' => 'calix-smx']);
    }
}
