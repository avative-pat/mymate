import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiClient } from '../../../lib/apiClient';

export interface PluginFrontend {
    js?: string;
    css?: string;
}

export interface PluginInfo {
    id: string;
    name: string;
    version: string;
    description: string;
    active: boolean;
    has_settings: boolean;
    /** Absolute asset URLs — only present while the plugin is active. */
    frontend: PluginFrontend | null;
}

export interface PluginUiFeature {
    id: string;
    label: string;
    plugin: string;
}

export interface PluginCredentialType {
    type: string;
    label: string;
    plugin: string;
}

export interface PluginDeviceType {
    type: string;
    label: string;
    abbr: string;
    plugin: string | null;
}

export interface PluginPollMethod {
    method: string;
    label: string;
    plugin: string | null;
}

export interface PluginsPayload {
    plugins: PluginInfo[];
    ui_features: PluginUiFeature[];
    credential_types: PluginCredentialType[];
    /** Core + active plugin device types for pickers/badges. */
    device_types: PluginDeviceType[];
    /** Core + active plugin poll methods for pickers. */
    poll_methods?: PluginPollMethod[];
}

export interface PluginSettingsField {
    key: string;
    label: string;
    type: 'text' | 'url' | 'password' | 'toggle';
    secret?: boolean;
    required?: boolean;
    placeholder?: string;
    help?: string;
}

export interface PluginSettingsPayload {
    fields: PluginSettingsField[];
    values: Record<string, unknown>;
    can_test: boolean;
}

const pluginsKey = ['plugins'] as const;

export function usePlugins() {
    return useQuery({
        queryKey: pluginsKey,
        queryFn: async (): Promise<PluginsPayload> => {
            const { data } = await apiClient.get<{ data: PluginsPayload }>('/plugins');
            return data.data;
        },
    });
}

export function useInstallPlugin() {
    const qc = useQueryClient();
    return useMutation({
        mutationFn: async (file: File): Promise<PluginsPayload> => {
            const body = new FormData();
            body.append('bundle', file);
            const { data } = await apiClient.post<{ data: PluginsPayload }>('/plugins', body, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            return data.data;
        },
        onSuccess: (data) => qc.setQueryData(pluginsKey, data),
    });
}

export function useUpdatePlugin() {
    const qc = useQueryClient();
    return useMutation({
        mutationFn: async ({ id, active }: { id: string; active: boolean }): Promise<PluginsPayload> => {
            const { data } = await apiClient.put<{ data: PluginsPayload }>(`/plugins/${id}`, { active });
            return data.data;
        },
        onSuccess: (data) => qc.setQueryData(pluginsKey, data),
    });
}

export function useRemovePlugin() {
    const qc = useQueryClient();
    return useMutation({
        mutationFn: async (id: string): Promise<PluginsPayload> => {
            const { data } = await apiClient.delete<{ data: PluginsPayload }>(`/plugins/${id}`);
            return data.data;
        },
        onSuccess: (data) => qc.setQueryData(pluginsKey, data),
    });
}

export function usePluginSettings(id: string | null) {
    return useQuery({
        queryKey: ['plugin-settings', id],
        enabled: !!id,
        queryFn: async (): Promise<PluginSettingsPayload> => {
            const { data } = await apiClient.get<{ data: PluginSettingsPayload }>(`/plugins/${id}/settings`);
            return data.data;
        },
    });
}

export function useSavePluginSettings(id: string) {
    const qc = useQueryClient();
    return useMutation({
        mutationFn: async (settings: Record<string, unknown>): Promise<PluginSettingsPayload> => {
            const { data } = await apiClient.put<{ data: PluginSettingsPayload }>(`/plugins/${id}/settings`, { settings });
            return data.data;
        },
        onSuccess: (data) => qc.setQueryData(['plugin-settings', id], data),
    });
}

export function useTestPluginSettings(id: string) {
    return useMutation({
        mutationFn: async (): Promise<{ ok: boolean; error?: string | null }> => {
            const { data } = await apiClient.post<{ ok: boolean; error?: string | null }>(`/plugins/${id}/settings/test`);
            return data;
        },
    });
}
