<?php

namespace App\Plugins\Contracts;

/**
 * Optional hook: work the poll loop should run for an enabled plugin (sync, status pull, …).
 * Invoked from `mymate:loop` on the throughput/poll cadence. Must be cheap to call when the
 * plugin is a no-op, and must not throw into the loop (the manager catches and logs).
 */
interface ContributesLoopTicks
{
    public function onLoopTick(): void;
}
