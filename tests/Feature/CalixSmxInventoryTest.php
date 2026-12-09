<?php

namespace Tests\Feature;

use App\Enums\DiscoveryStatus;
use App\Enums\PollMethod;
use App\Models\DiscoveryCandidate;
use App\Models\PluginExternalLink;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use Examples\CalixSmx\SmxClient;
use Examples\CalixSmx\SmxSettings;
use Examples\CalixSmx\SyncSmxInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalixSmxInventoryTest extends TestCase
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

    private function sync(): array
    {
        return (new SyncSmxInventory(new SmxClient(SmxSettings::make())))();
    }

    public function test_sync_offers_olts_and_onts_in_discovery_without_creating_devices(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        $this->configure();

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/config/device/olt-a/ont')) {
                return Http::response([
                    ['ont-id' => '1', 'name' => 'ont-1', 'serial-number' => 'ONT SERIAL'],
                ], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    [
                        'name' => 'olt-a',
                        'address' => '198.51.100.10',
                        'model' => 'E7-2',
                        'systemMacAddress' => 'aa:bb:cc:dd:ee:ff',
                        'serialNumber' => 'SN1',
                    ],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $stats = $this->sync();
        $this->assertNull($stats['error'], $stats['error'] ?? '');
        $this->assertSame(1, $stats['olts']);
        $this->assertSame(1, $stats['onts']);

        $this->assertDatabaseCount('devices', 0);
        $this->assertDatabaseCount('discovery_candidates', 2);

        $olt = DiscoveryCandidate::query()->where('plugin_external_id', 'calix-smx:olt:olt-a')->first();
        $this->assertNotNull($olt);
        $this->assertSame(DiscoveryCandidate::SOURCE_SMX, $olt->source);
        $this->assertSame('198.51.100.10', $olt->ip);
        $this->assertSame(DiscoveryStatus::New, $olt->status);

        $ont = DiscoveryCandidate::query()->where('plugin_external_id', 'calix-smx:ont:olt-a/1')->first();
        $this->assertNotNull($ont);
        $this->assertSame('198.51.100.10', $ont->ip);

        $this->assertSame(2, PluginExternalLink::query()->where('plugin_id', 'calix-smx')->count());
    }

    public function test_promote_smx_candidate_creates_ping_only_device_and_keeps_external_link(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        $this->configure();

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/config/device/olt-b/ont')) {
                return Http::response([], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    ['name' => 'olt-b', 'address' => '198.51.100.20', 'model' => 'E7-2'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $stats = $this->sync();
        $this->assertNull($stats['error']);

        $candidate = DiscoveryCandidate::query()->where('plugin_external_id', 'calix-smx:olt:olt-b')->firstOrFail();

        $res = $this->postJson('/api/discovery-candidates/'.$candidate->id.'/approve');
        $res->assertCreated();
        $deviceId = $res->json('data.id');
        $this->assertNotNull($deviceId);

        $this->assertDatabaseHas('devices', [
            'id' => $deviceId,
            'mgmt_ip' => '198.51.100.20',
            'poll_method' => PollMethod::None->value,
            'device_type' => 'olt',
        ]);

        $link = PluginExternalLink::query()->where('external_id', 'olt:olt-b')->firstOrFail();
        $this->assertSame($deviceId, $link->device_id);

        $this->getJson('/api/devices/'.$deviceId)
            ->assertOk()
            ->assertJsonPath('data.device_type', 'olt')
            ->assertJsonPath('data.smx.kind', 'olt')
            ->assertJsonPath('data.smx.external_id', 'olt:olt-b');

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonFragment(['type' => 'olt', 'label' => 'OLT'])
            ->assertJsonFragment(['type' => 'ont', 'label' => 'ONT']);
    }

    public function test_ignored_candidates_are_not_reopened_by_sync(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        $this->configure();

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, '/config/device/olt-c/ont')) {
                return Http::response([], 200);
            }
            if (str_contains($url, '/config/device')) {
                return Http::response([
                    ['name' => 'olt-c', 'address' => '198.51.100.30', 'model' => 'E7-2'],
                ], 200);
            }

            return Http::response(['message' => 'unexpected '.$url], 500);
        });

        $this->sync();
        $candidate = DiscoveryCandidate::query()->where('plugin_external_id', 'calix-smx:olt:olt-c')->firstOrFail();
        $this->postJson('/api/discovery-candidates/'.$candidate->id.'/ignore')->assertOk();

        $this->sync();
        $candidate->refresh();
        $this->assertSame(DiscoveryStatus::Ignored, $candidate->status);
    }
}
