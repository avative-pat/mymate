import { useEffect, useRef } from 'react';

/** Hosts a plugin-provided mount(el) callback in a React tree; cleans up on unmount. */
export function PluginMount({
    mount,
    deps = [],
}: {
    mount: (el: HTMLElement) => void | (() => void);
    deps?: unknown[];
}) {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const el = ref.current;
        if (!el) return;
        el.replaceChildren();
        const cleanup = mount(el);
        return () => {
            if (typeof cleanup === 'function') cleanup();
            el.replaceChildren();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, deps);

    return <div ref={ref} className="mymate-plugin-mount min-w-0" />;
}
