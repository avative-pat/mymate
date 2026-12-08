<?php

namespace App\Plugins\Contracts;

/**
 * Optional hook: UI feature flags the SPA can gate on (settings panels, inspector sections, …).
 *
 * @phpstan-type UiFeature array{id: string, label: string}
 */
interface ContributesUi
{
    /**
     * Features this plugin exposes when enabled.
     *
     * @return list<UiFeature>
     */
    public function uiFeatures(): array;
}
