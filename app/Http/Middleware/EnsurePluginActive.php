<?php

namespace App\Http\Middleware;

use App\Plugins\PluginManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 404 when a named plugin is not installed or not active — keeps optional plugin routes and
 * surfaces hidden until Settings → Plugins activates them.
 */
class EnsurePluginActive
{
    public function __construct(private PluginManager $plugins) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $pluginId): Response
    {
        if (! $this->plugins->active($pluginId)) {
            abort(404);
        }

        return $next($request);
    }
}
