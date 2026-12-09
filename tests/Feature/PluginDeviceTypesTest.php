<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use App\Support\DeviceTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PluginDeviceTypesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $path = storage_path('app/plugins/noop');
        if (is_dir($path)) {
            File::deleteDirectory($path);
        }
    }

    private function installNoop(bool $active): void
    {
        $installer = app(PluginInstaller::class);
        if (\App\Models\InstalledPlugin::query()->whereKey('noop')->exists()) {
            $installer->uninstall('noop');
        }
        $installer->installDirectory(base_path('examples/plugins/noop'));
        $installer->setActive('noop', $active);
        app(PluginManager::class)->forget();
    }

    public function test_active_plugin_device_types_appear_in_catalog_and_validation(): void
    {
        $this->actingAsUser();
        $this->installNoop(true);

        $this->assertContains('noop-box', DeviceTypes::allowed());
        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonFragment(['type' => 'noop-box', 'label' => 'No-op box', 'abbr' => 'NOP']);

        $res = $this->postJson('/api/devices', [
            'name' => 'Box-1',
            'mgmt_ip' => '198.51.100.50',
            'poll_method' => 'none',
            'device_type' => 'noop-box',
            'place_on_map' => false,
        ]);
        $res->assertCreated();
        $this->assertSame('noop-box', $res->json('data.device_type'));
        $this->assertDatabaseHas('devices', ['id' => $res->json('data.id'), 'device_type' => 'noop-box']);
    }

    public function test_inactive_plugin_keeps_stored_type_but_blocks_new_assignment(): void
    {
        $this->actingAsUser();
        $this->installNoop(true);

        $device = Device::factory()->create([
            'name' => 'Kept',
            'mgmt_ip' => '198.51.100.51',
            'poll_method' => 'none',
            'device_type' => 'noop-box',
        ]);

        app(PluginInstaller::class)->setActive('noop', false);
        app(PluginManager::class)->forget();

        $this->assertNotContains('noop-box', DeviceTypes::allowed());
        $this->assertContains('noop-box', DeviceTypes::filterable());
        $this->assertSame('Noop Box', DeviceTypes::label('noop-box'));

        $this->getJson('/api/devices/'.$device->id)
            ->assertOk()
            ->assertJsonPath('data.device_type', 'noop-box');

        $this->postJson('/api/devices', [
            'name' => 'New',
            'mgmt_ip' => '198.51.100.52',
            'poll_method' => 'none',
            'device_type' => 'noop-box',
            'place_on_map' => false,
        ])->assertStatus(422);

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonMissing(['type' => 'noop-box', 'plugin' => 'noop']);
    }
}
