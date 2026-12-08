import { useEffect } from 'react';
import { usePlugins } from '../../features/settings/api/plugins';
import { installMyMatePluginsGlobal, syncPluginFrontends } from '../runtime';

/** Loads / unloads active plugin frontend bundles for the SPA lifetime. */
export function PluginFrontendLoader() {
    const { data } = usePlugins();

    useEffect(() => {
        installMyMatePluginsGlobal();
    }, []);

    useEffect(() => {
        if (!data) return;
        void syncPluginFrontends(data.plugins);
    }, [data]);

    return null;
}
