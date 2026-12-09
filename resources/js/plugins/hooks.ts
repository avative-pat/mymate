import { useSyncExternalStore } from 'react';
import {
    listDevicePanels,
    listPluginRoutes,
    listSettingsPages,
    subscribePluginRegistry,
    type PluginDeviceContext,
} from './runtime';

let settingsSnap: ReturnType<typeof listSettingsPages> = [];
let settingsKey = '';
let routesSnap: ReturnType<typeof listPluginRoutes> = [];
let routesKey = '';

function settingsSnapshot() {
    const next = listSettingsPages();
    const key = next.map((p) => `${p.pluginId}:${p.id}`).join('|');
    if (key !== settingsKey) {
        settingsKey = key;
        settingsSnap = next;
    }
    return settingsSnap;
}

function routesSnapshot() {
    const next = listPluginRoutes();
    const key = next.map((p) => `${p.pluginId}:${p.id}`).join('|');
    if (key !== routesKey) {
        routesKey = key;
        routesSnap = next;
    }
    return routesSnap;
}

export function usePluginSettingsPages() {
    return useSyncExternalStore(subscribePluginRegistry, settingsSnapshot);
}

export function usePluginRoutes() {
    return useSyncExternalStore(subscribePluginRegistry, routesSnapshot);
}

const deviceCache = new Map<string, ReturnType<typeof listDevicePanels>>();

export function usePluginDevicePanels(device: PluginDeviceContext) {
    const get = () => {
        const panels = listDevicePanels(device);
        const key = `${device.id}:${panels.map((p) => `${p.pluginId}:${p.id}`).join('|')}`;
        const prev = deviceCache.get(key);
        if (prev) return prev;
        deviceCache.clear();
        deviceCache.set(key, panels);
        return panels;
    };
    return useSyncExternalStore(subscribePluginRegistry, get);
}
