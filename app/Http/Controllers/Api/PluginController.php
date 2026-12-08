<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Plugin\UpdatePluginRequest;
use App\Plugins\PluginManager;
use Illuminate\Http\JsonResponse;

/**
 * Plugin catalog + enable toggles. Listing is available to any signed-in operator so the SPA can
 * gate plugin UI; changing enablement is admin-only (route middleware).
 */
class PluginController extends Controller
{
    public function index(PluginManager $plugins): JsonResponse
    {
        return response()->json([
            'data' => [
                'plugins' => $plugins->catalog(),
                'ui_features' => $plugins->uiFeatures(),
            ],
        ]);
    }

    public function update(string $plugin, UpdatePluginRequest $request, PluginManager $plugins): JsonResponse
    {
        if ($plugins->get($plugin) === null) {
            return response()->json(['message' => 'Unknown plugin.'], 404);
        }

        $plugins->setEnabled($plugin, (bool) $request->validated('enabled'));

        return response()->json([
            'data' => [
                'plugins' => $plugins->catalog(),
                'ui_features' => $plugins->uiFeatures(),
            ],
        ]);
    }
}
