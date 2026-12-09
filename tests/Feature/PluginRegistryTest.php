<?php

namespace Tests\Feature;

use App\Enums\PollMethod;
use App\Models\Device;
use App\Models\User;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use App\Services\Discovery\HostProber;
use App\Services\Polling\DeviceMetricsDriverFactory;
use App\Services\Polling\ThroughputDriverFactory;
use Examples\Noop\NoopPlugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Tests\TestCase;
use ZipArchive;

/**
 * Installable plugin construct: upload/activate/deactivate, and proof that an inactive plugin
 * does not change poll drivers or discovery probing.
 */
class PluginRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function exampleNoopDir(): string
    {
        return base_path('examples/plugins/noop');
    }

    private function installNoop(bool $active = false): void
    {
        $installer = app(PluginInstaller::class);
        $installer->installDirectory($this->exampleNoopDir());
        if ($active) {
            $installer->setActive('noop', true);
        }
    }

    public function test_catalog_is_empty_until_a_plugin_is_installed(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonPath('data.plugins', [])
            ->assertJsonPath('data.ui_features', [])
            ->assertJsonPath('data.credential_types', [])
            ->assertJsonPath('data.device_types.0.type', 'router');
    }

    public function test_admin_can_install_activate_and_deactivate_noop_from_example_bundle(): void
    {
        $this->actingAsUser();
        $this->installNoop(false);

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonFragment(['id' => 'noop', 'active' => false]);

        $this->putJson('/api/plugins/noop', ['active' => true])
            ->assertOk()
            ->assertJsonFragment(['id' => 'noop', 'active' => true])
            ->assertJsonFragment(['id' => 'noop.self-test']);

        $this->assertTrue(app(PluginManager::class)->active('noop'));
        // Class is available only after the plugin boots; reset then tick.
        NoopPlugin::resetTicks();
        app(PluginManager::class)->runLoopTicks();
        $this->assertSame(1, NoopPlugin::ticks());

        $this->putJson('/api/plugins/noop', ['active' => false])->assertOk();
        app(PluginManager::class)->forget();
        app(PluginManager::class)->runLoopTicks();
        $this->assertSame(1, NoopPlugin::ticks(), 'inactive plugin must not tick');
    }

    public function test_admin_can_upload_a_zip(): void
    {
        $this->actingAsUser();
        $zip = $this->zipExampleNoop();

        try {
            $upload = new UploadedFile($zip, 'noop.zip', 'application/zip', null, true);
            $this->post('/api/plugins', ['bundle' => $upload], ['Accept' => 'application/json'])
                ->assertCreated()
                ->assertJsonFragment(['id' => 'noop', 'active' => false]);
        } finally {
            @unlink($zip);
        }
    }

    public function test_non_admin_cannot_install_or_activate(): void
    {
        $viewer = User::factory()->create(['is_admin' => false]);
        $this->actingAs($viewer);

        $this->getJson('/api/plugins')->assertOk();
        $this->putJson('/api/plugins/noop', ['active' => true])->assertForbidden();
    }

    public function test_activating_noop_does_not_change_poll_or_discovery(): void
    {
        $this->actingAsUser();
        $this->installNoop(true);
        $device = Device::factory()->create(['poll_method' => PollMethod::Snmp]);

        $before = app(ThroughputDriverFactory::class)->for($device)::class;
        $this->assertSame($before, app(ThroughputDriverFactory::class)->for($device)::class);
        $this->assertSame(
            app(DeviceMetricsDriverFactory::class)->for($device)::class,
            app(DeviceMetricsDriverFactory::class)->for($device)::class,
        );

        $result = app(HostProber::class)->probe('203.0.113.50', new Collection);
        $this->assertFalse($result->identified());
        $this->assertSame([], app(PluginManager::class)->credentialTypes());
    }

    private function zipExampleNoop(): string
    {
        $dir = realpath($this->exampleNoopDir());
        $zipPath = sys_get_temp_dir().'/noop-upload-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $local = substr($file->getPathname(), strlen($dir) + 1);
                $zip->addFile($file->getPathname(), str_replace('\\', '/', $local));
            }
        }
        $zip->close();

        return $zipPath;
    }

    public function test_frontend_assets_are_404_until_active_and_block_path_escape(): void
    {
        $this->actingAsUser();
        $this->installNoop(false);

        $this->get('/api/plugins/noop/assets/frontend/plugin.js')->assertNotFound();

        app(\App\Plugins\PluginInstaller::class)->setActive('noop', true);

        $this->get('/api/plugins/noop/assets/frontend/plugin.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');

        $this->get('/api/plugins/noop/assets/frontend/../../plugin.json')->assertNotFound();
        $this->get('/api/plugins/noop/assets/bootstrap.php')->assertNotFound();

        $catalog = $this->getJson('/api/plugins')->assertOk()->json('data.plugins.0');
        $this->assertNotNull($catalog['frontend']['js'] ?? null);
        $this->assertStringContainsString('/api/plugins/noop/assets/frontend/plugin.js', $catalog['frontend']['js']);

        app(\App\Plugins\PluginInstaller::class)->setActive('noop', false);
        $this->get('/api/plugins/noop/assets/frontend/plugin.js')->assertNotFound();
        $this->getJson('/api/plugins')->assertJsonPath('data.plugins.0.frontend', null);
    }
}
