import { PuzzlePiece } from '@phosphor-icons/react';
import { Toggle } from '../../../components/Toggle';
import { pushToast } from '../../../lib/toast';
import { validationMessage } from '../../../lib/apiClient';
import { usePlugins, useUpdatePlugin } from '../api/plugins';

const card = 'min-w-0 rounded-2xl bg-white/[0.02] p-5 ring-1 ring-white/[0.06]';

/**
 * First-party optional plugins. Each plugin is off until an admin enables it here; disabled
 * plugins must not affect poll, discovery, or the rest of the UI.
 */
export function PluginsSection() {
    const { data, isLoading } = usePlugins();
    const update = useUpdatePlugin();

    if (isLoading || !data) {
        return (
            <section className={card}>
                <p className="text-xs text-white/40">Loading plugins…</p>
            </section>
        );
    }

    return (
        <section className={card}>
            <div className="mb-4 flex items-start gap-3">
                <span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-emerald-500/15 text-emerald-300 ring-1 ring-emerald-400/20">
                    <PuzzlePiece weight="light" className="h-5 w-5" />
                </span>
                <div className="min-w-0">
                    <h2 className="text-sm font-bold text-white">Plugins</h2>
                    <p className="mt-1 text-xs leading-relaxed text-white/40">
                        Optional extensions that stay off until you turn them on. Enabling one never
                        changes how RouterOS or SNMP devices are polled.
                    </p>
                </div>
            </div>

            {data.plugins.length === 0 ? (
                <p className="text-xs text-white/40">No plugins are installed on this instance.</p>
            ) : (
                <ul className="divide-y divide-white/[0.06]">
                    {data.plugins.map((plugin) => (
                        <li key={plugin.id} className="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
                            <div className="min-w-0">
                                <p className="text-sm font-medium text-white/90">{plugin.name}</p>
                                <p className="mt-0.5 text-xs leading-relaxed text-white/40">{plugin.description}</p>
                                <p className="mt-1 font-mono text-[10px] uppercase tracking-wider text-white/25">{plugin.id}</p>
                            </div>
                            <Toggle
                                checked={plugin.enabled}
                                disabled={update.isPending}
                                onChange={(enabled) => {
                                    update.mutate(
                                        { id: plugin.id, enabled },
                                        {
                                            onSuccess: () =>
                                                pushToast({
                                                    title: enabled ? `${plugin.name} enabled` : `${plugin.name} disabled`,
                                                    tone: 'info',
                                                }),
                                            onError: (err) =>
                                                pushToast({
                                                    title: "Couldn't update plugin",
                                                    detail: validationMessage(err),
                                                    tone: 'down',
                                                }),
                                        },
                                    );
                                }}
                                label={`Enable ${plugin.name}`}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
