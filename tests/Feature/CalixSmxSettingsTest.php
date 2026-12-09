<?php

namespace Tests\Feature;

use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use App\Support\CredentialTypes;
use Examples\CalixSmx\SmxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Calix SMx as an installable example bundle: settings + HTTPS test via the generic plugin API.
 */
class CalixSmxSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PLUGIN_ID = 'calix-smx';

    private function installAndActivate(): void
    {
        $installer = app(PluginInstaller::class);
        $installer->installDirectory(base_path('examples/plugins/calix-smx'));
        $installer->setActive(self::PLUGIN_ID, true);
        // Boot so example plugin classes are autoloaded for direct test helpers.
        $this->assertNotNull(app(PluginManager::class)->getActive(self::PLUGIN_ID));
    }

    public function test_settings_unavailable_until_plugin_is_installed_and_active(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/plugins/'.self::PLUGIN_ID.'/settings')->assertNotFound();
        $this->putJson('/api/plugins/'.self::PLUGIN_ID.'/settings', [
            'settings' => [
                'base_url' => 'https://smx.example.com:18443',
                'username' => 'api',
                'password' => 'secret',
            ],
        ])->assertNotFound();
        $this->postJson('/api/plugins/'.self::PLUGIN_ID.'/settings/test')->assertNotFound();
    }

    public function test_activating_plugin_exposes_settings_and_smx_credential_type(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();

        $this->getJson('/api/plugins')
            ->assertOk()
            ->assertJsonFragment(['id' => self::PLUGIN_ID, 'active' => true, 'has_settings' => true])
            ->assertJsonFragment(['id' => 'calix-smx.settings'])
            ->assertJsonFragment(['type' => 'smx', 'label' => 'Calix SMx API'])
            ->assertJsonFragment(['method' => 'smx', 'label' => 'Calix SMx']);

        $this->assertContains('smx', CredentialTypes::allowed());

        $this->getJson('/api/plugins/'.self::PLUGIN_ID.'/settings')
            ->assertOk()
            ->assertJsonPath('data.values.configured', false)
            ->assertJsonPath('data.values.require_tls', true)
            ->assertJsonPath('data.values.test_path', '/rest/v1/config/version')
            ->assertJsonPath('data.can_test', true)
            ->assertJsonFragment(['key' => 'require_tls']);
    }

    public function test_admin_can_save_connection_and_secrets_are_not_returned(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();

        $this->putJson('/api/plugins/'.self::PLUGIN_ID.'/settings', [
            'settings' => [
                'base_url' => 'https://smx.example.com:18443',
                'username' => 'api-user',
                'password' => 'api-pass',
            ],
        ])->assertOk()
            ->assertJsonPath('data.values.configured', true)
            ->assertJsonPath('data.values.username_set', true)
            ->assertJsonPath('data.values.password_set', true)
            ->assertJsonMissing(['username' => 'api-user'])
            ->assertJsonMissing(['password' => 'api-pass']);

        $settings = SmxSettings::make();
        $this->assertSame('https://smx.example.com:18443/rest/v1', $settings->baseUrl());
        $this->assertSame('api-user', $settings->username());
        $this->assertSame('api-pass', $settings->password());
        $this->assertTrue($settings->requireTls());
        $this->assertSame('https://smx.example.com:18443/rest/v1/config/version', $settings->testUrl());
    }

    public function test_require_tls_defaults_on_and_can_be_turned_off(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();

        $this->assertTrue(SmxSettings::make()->requireTls());

        $this->putJson('/api/plugins/'.self::PLUGIN_ID.'/settings', [
            'settings' => [
                'base_url' => 'https://smx.example.com:18443',
                'username' => 'api-user',
                'password' => 'api-pass',
                'require_tls' => false,
            ],
        ])->assertOk()
            ->assertJsonPath('data.values.require_tls', false);

        $this->assertFalse(SmxSettings::make()->requireTls());

        $this->putJson('/api/plugins/'.self::PLUGIN_ID.'/settings', [
            'settings' => [
                'require_tls' => true,
            ],
        ])->assertOk()
            ->assertJsonPath('data.values.require_tls', true);

        $this->assertTrue(SmxSettings::make()->requireTls());
    }

    public function test_connection_test_hits_swagger_config_version(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        SmxSettings::make()->save([
            'base_url' => 'https://smx.example.com:18443/rest/v1',
            'username' => 'api-user',
            'password' => 'api-pass',
        ]);

        Http::fake([
            'https://smx.example.com:18443/rest/v1/config/version' => Http::response(['version' => '1.0.0'], 200),
        ]);

        $this->postJson('/api/plugins/'.self::PLUGIN_ID.'/settings/test')
            ->assertOk()
            ->assertJsonPath('ok', true);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://smx.example.com:18443/rest/v1/config/version'
                && $request->hasHeader('Authorization')
                && str_starts_with($request->header('Authorization')[0], 'Basic ');
        });
    }

    public function test_connection_test_reports_auth_failure(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();
        SmxSettings::make()->save([
            'base_url' => 'https://smx.example.com:18443',
            'username' => 'bad',
            'password' => 'creds',
        ]);

        Http::fake([
            'https://smx.example.com:18443/rest/v1/config/version' => Http::response(['message' => 'no'], 401),
        ]);

        $this->postJson('/api/plugins/'.self::PLUGIN_ID.'/settings/test')
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_rejects_non_https_base_url(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();

        $this->putJson('/api/plugins/'.self::PLUGIN_ID.'/settings', [
            'settings' => [
                'base_url' => 'http://smx.example.com:18443',
                'username' => 'api',
                'password' => 'secret',
            ],
        ])->assertStatus(422);
    }

    public function test_smx_credential_type_only_allowed_when_plugin_active(): void
    {
        $this->actingAsUser();

        $this->postJson('/api/credentials', [
            'name' => 'SMx login',
            'type' => 'smx',
            'username' => 'api',
            'password' => 'secret',
        ])->assertStatus(422);

        $this->installAndActivate();

        $this->postJson('/api/credentials', [
            'name' => 'SMx login',
            'type' => 'smx',
            'username' => 'api',
            'password' => 'secret',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'smx');
    }

    public function test_deactivating_stops_settings_and_credential_type(): void
    {
        $this->actingAsUser();
        $this->installAndActivate();

        $this->putJson('/api/plugins/'.self::PLUGIN_ID, ['active' => false])->assertOk();
        app(PluginManager::class)->forget();

        $this->getJson('/api/plugins/'.self::PLUGIN_ID.'/settings')->assertNotFound();
        $this->assertNotContains('smx', CredentialTypes::allowed());
    }

    public function test_frontend_assets_served_when_active(): void
    {
        $this->actingAsUser();
        $this->get('/api/plugins/calix-smx/assets/frontend/plugin.js')->assertNotFound();

        $this->installAndActivate();

        $this->get('/api/plugins/calix-smx/assets/frontend/plugin.js')->assertOk();
        $this->get('/api/plugins/calix-smx/assets/frontend/plugin.css')->assertOk();

        $js = $this->getJson('/api/plugins')->assertOk()->json('data.plugins.0.frontend.js');
        $this->assertIsString($js);
        $this->assertStringContainsString('/assets/frontend/plugin.js', $js);
    }
}
