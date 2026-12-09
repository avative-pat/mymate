import { getPluginRoute } from '../runtime';
import { usePluginRoutes } from '../hooks';
import { PluginMount } from './PluginMount';

export { usePluginRoutes };

export function PluginRouteView({ pluginId, routeId }: { pluginId: string; routeId: string }) {
    usePluginRoutes(); // re-render when registry changes
    const route = getPluginRoute(pluginId, routeId);
    if (!route) {
        return (
            <div className="p-6 text-sm text-white/50">Plugin page unavailable (plugin inactive or not loaded).</div>
        );
    }
    return (
        <div className="h-full overflow-y-auto p-6 lg:p-8">
            <div className="mx-auto max-w-6xl">
                <h1 className="mb-4 text-base font-bold text-white">{route.label}</h1>
                <PluginMount mount={route.mount} deps={[pluginId, routeId]} />
            </div>
        </div>
    );
}
