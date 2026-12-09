import type { DeviceType } from '../types';
import { CORE_DEVICE_TYPE_OPTIONS, resolveDeviceTypeMeta, useDeviceTypeOptions } from '../lib/deviceTypes';

const FALLBACK_TINT = 'bg-white/5 text-white/40 ring-white/10';
const CORE_TINT: Record<string, string> = {
    internet: 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/25',
    router: 'bg-sky-500/15 text-sky-300 ring-sky-400/25',
    switch: 'bg-violet-500/15 text-violet-300 ring-violet-400/25',
    ap: 'bg-fuchsia-500/15 text-fuchsia-300 ring-fuchsia-400/25',
    server: 'bg-amber-500/15 text-amber-300 ring-amber-400/25',
    unknown: FALLBACK_TINT,
};

/** Shared mono type badge (NET/RTR/SW/AP/SRV/DEV + plugin abbrs) used by the map inspector + device list. */
export function DeviceTypeBadge({ type, className = '' }: { type: DeviceType; className?: string }) {
    const options = useDeviceTypeOptions();
    const meta = resolveDeviceTypeMeta(type, options.length ? options : CORE_DEVICE_TYPE_OPTIONS);
    const tint = CORE_TINT[meta.value] ?? 'bg-cyan-500/15 text-cyan-300 ring-cyan-400/25';

    return (
        <span
            className={`grid shrink-0 place-items-center rounded-md font-mono text-[10px] font-semibold ring-1 ${tint} ${className}`}
            title={meta.label}
        >
            {meta.abbr}
        </span>
    );
}
