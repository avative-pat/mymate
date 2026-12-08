import type { Device } from '../../types';
import { usePluginDevicePanels } from '../hooks';
import type { PluginDeviceContext } from '../runtime';
import { PluginMount } from './PluginMount';

function toCtx(device: Device): PluginDeviceContext {
    return {
        ...device,
        id: device.id,
        name: device.name,
        mgmt_ip: device.mgmt_ip,
        poll_method: device.poll_method,
    } as PluginDeviceContext;
}

/** Renders device inspector sections contributed by active plugin frontends. */
export function PluginDevicePanels({ device }: { device: Device }) {
    const panels = usePluginDevicePanels(toCtx(device));
    if (panels.length === 0) return null;

    return (
        <>
            {panels.map((panel) => (
                <section key={`${panel.pluginId}:${panel.id}`} className="space-y-2">
                    <h3 className="text-[11px] font-semibold uppercase tracking-wider text-white/40">{panel.label}</h3>
                    <PluginMount
                        mount={(el) => panel.mount(el, { device: toCtx(device) })}
                        deps={[device.id, panel.pluginId, panel.id]}
                    />
                </section>
            ))}
        </>
    );
}
