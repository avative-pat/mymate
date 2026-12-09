<?php

namespace App\Plugins\Contracts;

/**
 * Plugins may register extra poll methods (beyond SNMP / RouterOS / none) while active.
 * The method slug is stored on devices; when the plugin is inactive the value remains valid
 * but the plugin's status poll stops (core must not throw on the stored method).
 */
interface ContributesPollMethods
{
    /**
     * @return list<array{method: string, label: string}>
     */
    public function pollMethods(): array;
}
