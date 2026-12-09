<?php

namespace App\Plugins\Contracts;

/**
 * Optional hook: declarative settings the core Plugins UI can render for an active plugin.
 *
 * @phpstan-type SettingsField array{
 *   key: string,
 *   label: string,
 *   type: 'text'|'url'|'password'|'toggle',
 *   secret?: bool,
 *   required?: bool,
 *   placeholder?: string,
 *   help?: string
 * }
 */
interface ContributesSettings
{
    /**
     * Field schema for the generic settings form.
     *
     * @return list<SettingsField>
     */
    public function settingsFields(): array;

    /**
     * Public view of current settings (never include raw secrets — use `*_set` flags).
     *
     * @return array<string, mixed>
     */
    public function settingsView(): array;

    /**
     * Persist settings from the generic form. Secrets use write-only blank-keep semantics.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveSettings(array $input): void;

    /**
     * Optional connection / health test. Return null when the plugin has no test action.
     *
     * @return array{ok: bool, error: ?string}|null
     */
    public function testSettings(): ?array;
}
