import { useMemo } from 'react';
import { usePlugins, type PluginDeviceType } from '../features/settings/api/plugins';

/** Core device types always available (matches App\Enums\DeviceType). */
export type CoreDeviceType = 'router' | 'switch' | 'ap' | 'server' | 'internet' | 'unknown';

/** Stored device_type may be a core value or an active-plugin slug. */
export type DeviceType = CoreDeviceType | (string & {});

export interface DeviceTypeOption {
    value: DeviceType;
    label: string;
    abbr: string;
    plugin?: string | null;
}

export const CORE_DEVICE_TYPE_OPTIONS: DeviceTypeOption[] = [
    { value: 'router', label: 'Router', abbr: 'RTR' },
    { value: 'switch', label: 'Switch', abbr: 'SW' },
    { value: 'ap', label: 'Access point', abbr: 'AP' },
    { value: 'server', label: 'Server', abbr: 'SRV' },
    { value: 'internet', label: 'Internet', abbr: 'NET' },
    { value: 'unknown', label: 'Unknown', abbr: 'DEV' },
];

function degradedLabel(type: string): string {
    const slug = type.trim().toLowerCase();
    if (!slug) return 'Unknown';
    return slug.replace(/[-_]/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function degradedAbbr(type: string): string {
    const slug = type.trim().toLowerCase().replace(/[-_]/g, '');
    return (slug.slice(0, 3) || 'DEV').toUpperCase();
}

/** Merge core + active plugin types from the plugins catalog payload. */
export function mergeDeviceTypeOptions(pluginTypes: PluginDeviceType[] | undefined | null): DeviceTypeOption[] {
    const seen = new Set(CORE_DEVICE_TYPE_OPTIONS.map((o) => o.value));
    const extra: DeviceTypeOption[] = [];
    for (const row of pluginTypes ?? []) {
        if (!row?.type || seen.has(row.type)) continue;
        seen.add(row.type);
        extra.push({
            value: row.type,
            label: row.label || degradedLabel(row.type),
            abbr: (row.abbr || degradedAbbr(row.type)).slice(0, 4),
            plugin: row.plugin ?? null,
        });
    }
    return [...CORE_DEVICE_TYPE_OPTIONS, ...extra];
}

/** Resolve label/abbr for a stored type (degrades when the plugin is gone). */
export function resolveDeviceTypeMeta(type: string | null | undefined, options: DeviceTypeOption[]): DeviceTypeOption {
    const value = (type || 'unknown') as DeviceType;
    return options.find((o) => o.value === value) ?? {
        value,
        label: degradedLabel(value),
        abbr: degradedAbbr(value),
        plugin: null,
    };
}

/** Live picker list: core + types from active plugins. */
export function useDeviceTypeOptions(): DeviceTypeOption[] {
    const { data } = usePlugins();
    return useMemo(() => mergeDeviceTypeOptions(data?.device_types ?? null), [data?.device_types]);
}
