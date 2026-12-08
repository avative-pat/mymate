<?php

namespace Tests\Feature;

use App\Enums\PollMethod;
use App\Models\Device;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Services\Discovery\HostProber;
use App\Services\Polling\DeviceMetricsDriverFactory;
use App\Services\Polling\ThroughputDriverFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use MyMate\Plugins\Noop\NoopPlugin;
use Tests\TestCase;

/**
 * Phase 0 plugin construct: catalog + UI enablement, and proof that toggling the no-op plugin
 * does not change poll drivers or discovery probing.
 */
class PluginRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_lists_noop_disabled_by_default(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonPath('data.plugins.0.id', 'noop')
            ->assertJsonPath('data.plugins.0.enabled', false)
            ->assertJsonPath('data.ui_features', []);
    }

    public function test_admin_can_enable_and_disable_noop_plugin(): void
    {
        $this->actingAsUser();
        NoopPlugin::resetTicks();

        $this->putJson('/api/settings/plugins/noop', ['enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.plugins.0.enabled', true)
            ->assertJsonPath('data.ui_features.0.id', 'noop.self-test');

        $this->assertTrue(app(PluginManager::class)->enabled('noop'));

        app(PluginManager::class)->runLoopTicks();
        $this->assertSame(1, NoopPlugin::ticks());

        $this->putJson('/api/settings/plugins/noop', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.plugins.0.enabled', false)
            ->assertJsonPath('data.ui_features', []);

        app(PluginManager::class)->runLoopTicks();
        $this->assertSame(1, NoopPlugin::ticks(), 'disabled plugin must not tick');
    }

    public function test_non_admin_cannot_toggle_plugins(): void
    {
        $viewer = User::factory()->create(['is_admin' => false]);
        $this->actingAs($viewer);

        $this->getJson('/api/plugins')->assertOk();

        $this->putJson('/api/settings/plugins/noop', ['enabled' => true])->assertForbidden();
    }

    public function test_unknown_plugin_update_is_not_found(): void
    {
        $this->actingAsUser();

        $this->putJson('/api/settings/plugins/not-a-plugin', ['enabled' => true])->assertNotFound();
    }

    public function test_enabling_noop_does_not_change_poll_driver_selection(): void
    {
        $this->actingAsUser();
        $device = Device::factory()->create(['poll_method' => PollMethod::Snmp]);

        $before = app(ThroughputDriverFactory::class)->for($device)::class;
        $metricsBefore = app(DeviceMetricsDriverFactory::class)->for($device)::class;

        app(PluginManager::class)->setEnabled('noop', true);

        $this->assertSame($before, app(ThroughputDriverFactory::class)->for($device)::class);
        $this->assertSame($metricsBefore, app(DeviceMetricsDriverFactory::class)->for($device)::class);
        $this->assertSame(
            [PollMethod::Snmp, PollMethod::RouterOs],
            PollMethod::throughputMethods(),
        );
    }

    public function test_enabling_noop_does_not_change_discovery_prober_result_shape(): void
    {
        $this->actingAsUser();
        app(PluginManager::class)->setEnabled('noop', true);

        // Empty credential pool: HostProber returns an unidentified result immediately.
        $result = app(HostProber::class)->probe('203.0.113.50', new Collection);

        $this->assertFalse($result->identified());
        $this->assertNull($result->method);
        $this->assertNull($result->credentialId);
        $this->assertSame([], app(PluginManager::class)->credentialTypes());
    }
}
