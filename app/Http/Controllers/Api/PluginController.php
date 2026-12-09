<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Plugin\InstallPluginRequest;
use App\Http\Requests\Plugin\SavePluginSettingsRequest;
use App\Http\Requests\Plugin\UpdatePluginRequest;
use App\Plugins\Contracts\ContributesSettings;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

/**
 * Installable plugins: catalog for every operator (SPA gating); install / activate / remove /
 * settings are admin-only. Inactive or missing plugins contribute nothing.
 */
class PluginController extends Controller
{
    public function index(PluginManager $plugins): JsonResponse
    {
        return response()->json(['data' => $this->payload($plugins)]);
    }

    public function install(InstallPluginRequest $request, PluginInstaller $installer, PluginManager $plugins): JsonResponse
    {
        try {
            $installer->installUpload($request->file('bundle'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->payload($plugins)], 201);
    }

    public function update(string $plugin, UpdatePluginRequest $request, PluginInstaller $installer, PluginManager $plugins): JsonResponse
    {
        try {
            $installer->setActive($plugin, (bool) $request->validated('active'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        return response()->json(['data' => $this->payload($plugins)]);
    }

    public function destroy(string $plugin, PluginInstaller $installer, PluginManager $plugins): JsonResponse
    {
        try {
            $installer->uninstall($plugin);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        return response()->json(['data' => $this->payload($plugins)]);
    }

    public function showSettings(string $plugin, PluginManager $plugins): JsonResponse
    {
        $instance = $plugins->getActive($plugin);
        if (! $instance instanceof ContributesSettings) {
            return response()->json(['message' => 'Plugin settings unavailable.'], 404);
        }

        return response()->json(['data' => $this->settingsPayload($instance)]);
    }

    public function updateSettings(string $plugin, SavePluginSettingsRequest $request, PluginManager $plugins): JsonResponse
    {
        $instance = $plugins->getActive($plugin);
        if (! $instance instanceof ContributesSettings) {
            return response()->json(['message' => 'Plugin settings unavailable.'], 404);
        }

        $input = $request->input('settings');
        if (! is_array($input)) {
            $input = $request->except(['_token']);
        }

        try {
            $instance->saveSettings($input);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->settingsPayload($instance)]);
    }

    public function testSettings(string $plugin, PluginManager $plugins): JsonResponse
    {
        $instance = $plugins->getActive($plugin);
        if (! $instance instanceof ContributesSettings) {
            return response()->json(['message' => 'Plugin settings unavailable.'], 404);
        }

        $result = $instance->testSettings();
        if ($result === null) {
            return response()->json(['message' => 'This plugin has no connection test.'], 422);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /** @return array{plugins: list<array<string, mixed>>, ui_features: list<array<string, mixed>>, credential_types: list<array<string, mixed>>, device_types: list<array<string, mixed>>, poll_methods: list<array<string, mixed>>} */
    private function payload(PluginManager $plugins): array
    {
        return [
            'plugins' => $plugins->catalog(),
            'ui_features' => $plugins->uiFeatures(),
            'credential_types' => $plugins->credentialTypes(),
            'device_types' => \App\Support\DeviceTypes::options(),
            'poll_methods' => \App\Support\PollMethods::options(),
        ];
    }

    /** @return array{fields: list<array<string, mixed>>, values: array<string, mixed>, can_test: bool} */
    private function settingsPayload(ContributesSettings $instance): array
    {
        return [
            'fields' => $instance->settingsFields(),
            'values' => $instance->settingsView(),
            'can_test' => true,
        ];
    }
}
