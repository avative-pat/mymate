import { usePluginSettingsPages } from '../hooks';
import { PluginMount } from './PluginMount';

export { usePluginSettingsPages };

export function PluginSettingsPageHost({ pluginId, pageId }: { pluginId: string; pageId: string }) {
    const pages = usePluginSettingsPages();
    const page = pages.find((p) => p.pluginId === pluginId && p.id === pageId);
    if (!page) {
        return <p className="text-xs text-white/40">This plugin page is not available.</p>;
    }
    return <PluginMount mount={page.mount} deps={[pluginId, pageId]} />;
}

export function pluginSettingsTabId(pluginId: string, pageId: string): string {
    return `plugin:${pluginId}:${pageId}`;
}

export function parsePluginSettingsTabId(tabId: string): { pluginId: string; pageId: string } | null {
    if (!tabId.startsWith('plugin:')) return null;
    const parts = tabId.split(':');
    if (parts.length < 3) return null;
    return { pluginId: parts[1], pageId: parts.slice(2).join(':') };
}
