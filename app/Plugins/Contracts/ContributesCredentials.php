<?php

namespace App\Plugins\Contracts;

/**
 * Optional hook: declare credential types a plugin adds (e.g. a future `smx` type).
 * Core validation and Settings UI ask the {@see \App\Plugins\PluginManager} for the enabled set.
 *
 * Phase 0: declared for the registry; the noop plugin returns an empty list.
 *
 * @phpstan-type CredentialTypeContribution array{type: string, label: string}
 */
interface ContributesCredentials
{
    /**
     * Credential types this plugin adds when enabled.
     *
     * @return list<CredentialTypeContribution>
     */
    public function credentialTypes(): array;
}
