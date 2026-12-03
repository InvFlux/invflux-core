<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Diagnostics;

/**
 * Normalized outcome status for a diagnostic check run.
 *
 * A storage layer that keeps the status in an enumerated column lists the members in declaration
 * order, so a new status is appended, never inserted: growth at the end widens the column in place,
 * while a reordering is a destructive change.
 *
 * @api
 */
enum DiagnosticStatus: string
{
    case Ok = 'ok';

    /** Findings were repaired without anyone asking, and a fresh run found none left. */
    case AutoRepaired = 'auto_repaired';

    case Unresolvable = 'unresolvable';

    /** Findings were repaired because someone asked for it, and a fresh run found none left. */
    case Repaired = 'repaired';

    /** Whether nothing is left to act on: the check found nothing, or its findings were repaired. */
    public function isSettled(): bool
    {
        return self::Unresolvable !== $this;
    }
}
