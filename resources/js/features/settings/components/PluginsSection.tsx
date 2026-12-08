import { useRef, useState } from 'react';
import { PaperPlaneTilt, PuzzlePiece, Trash, UploadSimple } from '@phosphor-icons/react';
import { Toggle } from '../../../components/Toggle';
import { pushToast } from '../../../lib/toast';
import { validationMessage } from '../../../lib/apiClient';
import {
    useInstallPlugin,
    usePluginSettings,
    usePlugins,
    useRemovePlugin,
    useSavePluginSettings,
    useTestPluginSettings,
    useUpdatePlugin,
    type PluginInfo,
    type PluginSettingsField,
} from '../api/plugins';

const card = 'min-w-0 rounded-2xl bg-white/[0.02] p-5 ring-1 ring-white/[0.06]';
const field =
    'w-full rounded-xl bg-white/[0.03] px-3 py-2 text-sm text-white ring-1 ring-white/10 outline-none ' +
    'placeholder:text-white/30 [color-scheme:dark] ' +
    'transition duration-300 ease-fluid focus:bg-white/[0.05] focus:ring-2 focus:ring-emerald-400/60';

/**
 * Third-party installable plugins (WordPress-style). Upload a zip, activate it, optionally
 * configure settings the plugin declares. Inactive / not-installed plugins do nothing.
 */
export function PluginsSection() {
    const { data, isLoading } = usePlugins();
    const install = useInstallPlugin();
    const update = useUpdatePlugin();
    const remove = useRemovePlugin();
    const fileRef = useRef<HTMLInputElement>(null);
    const [settingsFor, setSettingsFor] = useState<string | null>(null);

    if (isLoading || !data) {
        return (
            <section className={card}>
                <p className="text-xs text-white/40">Loading plugins…</p>
            </section>
        );
    }

    function onUpload(file: File | undefined) {
        if (!file) return;
        install.mutate(file, {
            onSuccess: () => pushToast({ title: 'Plugin installed', detail: 'Activate it to load its hooks.', tone: 'info' }),
            onError: (err) => pushToast({ title: "Couldn't install plugin", detail: validationMessage(err), tone: 'down' }),
        });
        if (fileRef.current) fileRef.current.value = '';
    }

    return (
        <div className="space-y-6">
            <section className={card}>
                <div className="mb-4 flex items-start gap-3">
                    <span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-emerald-500/15 text-emerald-300 ring-1 ring-emerald-400/20">
                        <PuzzlePiece weight="light" className="h-5 w-5" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <h2 className="text-sm font-bold text-white">Plugins</h2>
                        <p className="mt-1 text-xs leading-relaxed text-white/40">
                            Install a plugin zip developed outside MyMate, then activate it. Only active plugins can
                            extend credentials, discovery, the poll loop, or settings — inactive ones are inert.
                        </p>
                    </div>
                    <div>
                        <input
                            ref={fileRef}
                            type="file"
                            accept=".zip,application/zip"
                            className="hidden"
                            onChange={(e) => onUpload(e.target.files?.[0])}
                        />
                        <button
                            type="button"
                            disabled={install.isPending}
                            onClick={() => fileRef.current?.click()}
                            className="flex items-center gap-1.5 rounded-full bg-white/[0.04] px-3 py-2 text-xs font-medium text-white/70 ring-1 ring-white/10 transition hover:text-white disabled:opacity-40"
                        >
                            <UploadSimple weight="bold" className="h-3.5 w-3.5" />
                            {install.isPending ? 'Installing…' : 'Upload zip'}
                        </button>
                    </div>
                </div>

                {data.plugins.length === 0 ? (
                    <p className="text-xs text-white/40">No plugins installed yet.</p>
                ) : (
                    <ul className="divide-y divide-white/[0.06]">
                        {data.plugins.map((plugin) => (
                            <PluginRow
                                key={plugin.id}
                                plugin={plugin}
                                busy={update.isPending || remove.isPending}
                                settingsOpen={settingsFor === plugin.id}
                                onToggleSettings={() => setSettingsFor((cur) => (cur === plugin.id ? null : plugin.id))}
                                onActive={(active) =>
                                    update.mutate(
                                        { id: plugin.id, active },
                                        {
                                            onSuccess: () =>
                                                pushToast({
                                                    title: active ? `${plugin.name} activated` : `${plugin.name} deactivated`,
                                                    tone: 'info',
                                                }),
                                            onError: (err) =>
                                                pushToast({ title: "Couldn't update plugin", detail: validationMessage(err), tone: 'down' }),
                                        },
                                    )
                                }
                                onRemove={() =>
                                    remove.mutate(plugin.id, {
                                        onSuccess: () => {
                                            if (settingsFor === plugin.id) setSettingsFor(null);
                                            pushToast({ title: `${plugin.name} removed`, tone: 'info' });
                                        },
                                        onError: (err) =>
                                            pushToast({ title: "Couldn't remove plugin", detail: validationMessage(err), tone: 'down' }),
                                    })
                                }
                            />
                        ))}
                    </ul>
                )}
            </section>

            {settingsFor && <PluginSettingsPanel pluginId={settingsFor} />}
        </div>
    );
}

function PluginRow({
    plugin,
    busy,
    settingsOpen,
    onToggleSettings,
    onActive,
    onRemove,
}: {
    plugin: PluginInfo;
    busy: boolean;
    settingsOpen: boolean;
    onToggleSettings: () => void;
    onActive: (active: boolean) => void;
    onRemove: () => void;
}) {
    return (
        <li className="flex flex-col gap-2 py-3 first:pt-0 last:pb-0">
            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-sm font-medium text-white/90">
                        {plugin.name}
                        <span className="ml-2 font-mono text-[10px] text-white/30">v{plugin.version}</span>
                    </p>
                    {plugin.description && <p className="mt-0.5 text-xs leading-relaxed text-white/40">{plugin.description}</p>}
                    <p className="mt-1 font-mono text-[10px] uppercase tracking-wider text-white/25">{plugin.id}</p>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    {plugin.active && plugin.has_settings && (
                        <button
                            type="button"
                            onClick={onToggleSettings}
                            className={`rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 transition ${
                                settingsOpen ? 'bg-emerald-500/20 text-emerald-200 ring-emerald-400/30' : 'text-white/50 ring-white/10 hover:text-white/80'
                            }`}
                        >
                            Settings
                        </button>
                    )}
                    <Toggle checked={plugin.active} disabled={busy} onChange={onActive} label={`Activate ${plugin.name}`} />
                    <button
                        type="button"
                        title="Remove plugin"
                        disabled={busy}
                        onClick={onRemove}
                        className="rounded-md p-1 text-white/35 hover:bg-rose-500/10 hover:text-rose-300 disabled:opacity-40"
                    >
                        <Trash weight="bold" className="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </li>
    );
}

function PluginSettingsPanel({ pluginId }: { pluginId: string }) {
    const { data, isLoading } = usePluginSettings(pluginId);
    const save = useSavePluginSettings(pluginId);
    const test = useTestPluginSettings(pluginId);
    const [draft, setDraft] = useState<Record<string, string>>({});

    if (isLoading || !data) {
        return (
            <section className={card}>
                <p className="text-xs text-white/40">Loading plugin settings…</p>
            </section>
        );
    }

    function valueFor(f: PluginSettingsField): string {
        if (draft[f.key] !== undefined) return draft[f.key];
        const v = data!.values[f.key];
        if (f.secret || f.type === 'password') return '';
        if (typeof v === 'boolean') return v ? '1' : '0';
        return v == null ? '' : String(v);
    }

    function submit() {
        const settings: Record<string, unknown> = {};
        for (const f of data!.fields) {
            const raw = draft[f.key];
            if (raw === undefined) continue; // omit untouched secrets
            if (f.type === 'toggle') settings[f.key] = raw === '1' || raw === 'true';
            else settings[f.key] = raw;
        }
        save.mutate(settings, {
            onSuccess: () => {
                setDraft({});
                pushToast({ title: 'Plugin settings saved', tone: 'info' });
            },
            onError: (err) => pushToast({ title: "Couldn't save settings", detail: validationMessage(err), tone: 'down' }),
        });
    }

    return (
        <section className={card}>
            <h3 className="mb-3 text-sm font-bold text-white">Plugin settings</h3>
            <div className="space-y-2.5">
                {data.fields.map((f) => (
                    <label key={f.key} className="block">
                        <span className="mb-1 block text-xs text-white/55">{f.label}</span>
                        {f.type === 'toggle' ? (
                            <Toggle
                                checked={valueFor(f) === '1' || valueFor(f) === 'true'}
                                onChange={(v) => setDraft((d) => ({ ...d, [f.key]: v ? '1' : '0' }))}
                                label={f.label}
                            />
                        ) : (
                            <input
                                className={field}
                                type={f.type === 'password' ? 'password' : 'text'}
                                placeholder={
                                    f.placeholder
                                    ?? (f.secret || f.type === 'password'
                                        ? ((data.values[`${f.key}_set`] ?? data.values[f.key + '_set']) ? 'Leave blank to keep' : undefined)
                                        : undefined)
                                }
                                value={valueFor(f)}
                                onChange={(e) => setDraft((d) => ({ ...d, [f.key]: e.target.value }))}
                                autoComplete="off"
                            />
                        )}
                        {f.help && <p className="mt-1 text-[11px] text-white/35">{f.help}</p>}
                    </label>
                ))}
            </div>
            <div className="mt-4 flex items-center justify-between gap-3">
                {data.can_test ? (
                    <button
                        type="button"
                        disabled={test.isPending}
                        onClick={() =>
                            test.mutate(undefined, {
                                onSuccess: (r) =>
                                    pushToast({
                                        title: r.ok ? 'Connection ok' : 'Connection failed',
                                        detail: r.error ?? undefined,
                                        tone: r.ok ? 'up' : 'down',
                                    }),
                                onError: (err) =>
                                    pushToast({ title: 'Connection failed', detail: validationMessage(err), tone: 'down' }),
                            })
                        }
                        className="flex items-center gap-1.5 rounded-full bg-white/[0.04] px-3 py-2 text-xs font-medium text-white/70 ring-1 ring-white/10 transition hover:text-white disabled:opacity-40"
                    >
                        <PaperPlaneTilt weight="bold" className="h-3.5 w-3.5" />
                        {test.isPending ? 'Testing…' : 'Test connection'}
                    </button>
                ) : (
                    <span />
                )}
                <button
                    type="button"
                    disabled={save.isPending}
                    onClick={submit}
                    className="rounded-full bg-emerald-500 px-5 py-2 text-sm font-semibold text-emerald-950 transition hover:bg-emerald-400 disabled:opacity-40"
                >
                    {save.isPending ? 'Saving…' : 'Save settings'}
                </button>
            </div>
        </section>
    );
}
