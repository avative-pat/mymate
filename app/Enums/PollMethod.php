<?php

namespace App\Enums;

enum PollMethod: string
{
    case Snmp = 'snmp';
    case RouterOs = 'routeros';

    /**
     * Ping-only: the device is pinged for up/down like any other,
     * but has **no throughput source** - the correct model for SNMP-less leaf devices
     * (cameras, PCs, unmanaged switches). It is deliberately excluded from the
     * throughput + interface-discovery loops (see LoopCommand's `[Snmp, RouterOs]`
     * selection), so it never generates a `poll: device poll failed` warning.
     */
    case None = 'none';

    /**
     * Calix SMx northbound status (plugin-contributed). No SNMP/RouterOS throughput and
     * not fping'd — reachability comes from SMx while the Calix plugin is active.
     * Stored value survives plugin deactivation without breaking the device row.
     */
    case Smx = 'smx';

    /** Whether this method has a throughput driver (i.e. gets throughput-polled + discovered). */
    public function pollsThroughput(): bool
    {
        return $this === self::Snmp || $this === self::RouterOs;
    }

    /** The methods that carry throughput - the canonical set the poll/discover loops select. */
    public static function throughputMethods(): array
    {
        return [self::Snmp, self::RouterOs];
    }

    /** Reachability is not driven by fping (plugin / external status poll). */
    public function skipsPing(): bool
    {
        return $this === self::Smx;
    }
}
