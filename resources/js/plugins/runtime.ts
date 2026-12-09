/**
 * Third-party plugin frontend host. Active plugins ship prebuilt JS that calls
 * `MyMatePlugins.register(...)`. Inactive / not-installed plugins are never loaded.
 */

export type PluginDeviceContext = {
    id: number;
    name: string;
    mgmt_ip: string | null;
    poll_method: string;
    [key: string]: unknown;
};

export type PluginSettingsPage = {
    id: string;
    label: string;
    mount: (el: HTMLElement) => void | (() => void);
};

export type PluginDevicePanel = {
    id: string;
    label: string;
    /** Return false to hide for this device. */
    match?: (device: PluginDeviceContext) => boolean;
    mount: (el: HTMLElement, ctx: { device: PluginDeviceContext }) => void | (() => void);
};

export type PluginRoute = {
    id: string;
    label: string;
    mount: (el: HTMLElement) => void | (() => void);
};

export type PluginContribution = {
    settingsPages?: PluginSettingsPage[];
    devicePanels?: PluginDevicePanel[];
    routes?: PluginRoute[];
};

type Entry = {
    contribution: PluginContribution;
    version: string;
};

const entries = new Map<string, Entry>();
const listeners = new Set<() => void>();

function emit() {
    listeners.forEach((l) => l());
}

export function subscribePluginRegistry(listener: () => void): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

export function registerPlugin(id: string, contribution: PluginContribution, version = ''): void {
    entries.set(id, { contribution, version });
    emit();
}

export function unregisterPlugin(id: string): void {
    if (entries.delete(id)) emit();
}

export function listSettingsPages(): Array<PluginSettingsPage & { pluginId: string }> {
    const out: Array<PluginSettingsPage & { pluginId: string }> = [];
    for (const [pluginId, e] of entries) {
        for (const page of e.contribution.settingsPages ?? []) {
            out.push({ ...page, pluginId });
        }
    }
    return out;
}

export function listDevicePanels(device: PluginDeviceContext): Array<PluginDevicePanel & { pluginId: string }> {
    const out: Array<PluginDevicePanel & { pluginId: string }> = [];
    for (const [pluginId, e] of entries) {
        for (const panel of e.contribution.devicePanels ?? []) {
            if (panel.match && !panel.match(device)) continue;
            out.push({ ...panel, pluginId });
        }
    }
    return out;
}

export function listPluginRoutes(): Array<PluginRoute & { pluginId: string }> {
    const out: Array<PluginRoute & { pluginId: string }> = [];
    for (const [pluginId, e] of entries) {
        for (const route of e.contribution.routes ?? []) {
            out.push({ ...route, pluginId });
        }
    }
    return out;
}

export function getPluginRoute(pluginId: string, routeId: string): PluginRoute | null {
    const e = entries.get(pluginId);
    return e?.contribution.routes?.find((r) => r.id === routeId) ?? null;
}

declare global {
    interface Window {
        MyMatePlugins?: {
            register: typeof registerPlugin;
            unregister: typeof unregisterPlugin;
        };
    }
}

/** Install the global that prebuilt plugin bundles call. */
export function installMyMatePluginsGlobal(): void {
    window.MyMatePlugins = {
        register: registerPlugin,
        unregister: unregisterPlugin,
    };
}

const loadedScripts = new Map<string, { jsUrl: string; cssUrl?: string; el: HTMLScriptElement; link?: HTMLLinkElement }>();

/**
 * Sync loaded script/link tags with the active plugin catalog. Removes assets for
 * plugins that are no longer active so their code cannot keep running contributions.
 */
export async function syncPluginFrontends(
    plugins: Array<{ id: string; active: boolean; version: string; frontend: { js?: string; css?: string } | null }>,
): Promise<void> {
    const wanted = new Map<string, { js: string; css?: string; version: string }>();
    for (const p of plugins) {
        if (!p.active || !p.frontend?.js) continue;
        wanted.set(p.id, { js: p.frontend.js, css: p.frontend.css, version: p.version });
    }

    // Unload removed / deactivated first (unregister + remove DOM nodes).
    for (const [id, loaded] of [...loadedScripts.entries()]) {
        if (!wanted.has(id) || wanted.get(id)!.js !== loaded.jsUrl) {
            unregisterPlugin(id);
            loaded.el.remove();
            loaded.link?.remove();
            loadedScripts.delete(id);
        }
    }

    for (const [id, spec] of wanted) {
        if (loadedScripts.has(id)) continue;
        const bust = `v=${encodeURIComponent(spec.version)}`;
        const jsUrl = spec.js.includes('?') ? `${spec.js}&${bust}` : `${spec.js}?${bust}`;
        let link: HTMLLinkElement | undefined;
        if (spec.css) {
            const cssUrl = spec.css.includes('?') ? `${spec.css}&${bust}` : `${spec.css}?${bust}`;
            link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = cssUrl;
            link.dataset.mymatePlugin = id;
            document.head.appendChild(link);
        }
        await new Promise<void>((resolve, reject) => {
            const el = document.createElement('script');
            el.src = jsUrl;
            el.async = true;
            el.dataset.mymatePlugin = id;
            el.onload = () => {
                loadedScripts.set(id, { jsUrl: spec.js, cssUrl: spec.css, el, link });
                resolve();
            };
            el.onerror = () => {
                link?.remove();
                el.remove();
                reject(new Error(`Failed to load plugin frontend: ${id}`));
            };
            document.head.appendChild(el);
        }).catch(() => {
            /* load errors are non-fatal for the shell */
        });
    }
}
