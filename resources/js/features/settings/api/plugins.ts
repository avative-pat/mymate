import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiClient } from '../../../lib/apiClient';

export interface PluginInfo {
    id: string;
    name: string;
    description: string;
    enabled: boolean;
}

export interface PluginUiFeature {
    id: string;
    label: string;
    plugin: string;
}

export interface PluginsPayload {
    plugins: PluginInfo[];
    ui_features: PluginUiFeature[];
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

export function useUpdatePlugin() {
    const qc = useQueryClient();
    return useMutation({
        mutationFn: async ({ id, enabled }: { id: string; enabled: boolean }): Promise<PluginsPayload> => {
            const { data } = await apiClient.put<{ data: PluginsPayload }>(`/settings/plugins/${id}`, { enabled });
            return data.data;
        },
        onSuccess: (data) => qc.setQueryData(pluginsKey, data),
    });
}
