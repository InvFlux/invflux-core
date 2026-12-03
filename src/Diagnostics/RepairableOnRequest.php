<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Diagnostics;

/**
 * A check whose repair runs when someone asks for it, not on every scheduled run.
 *
 * Most repairs are bookkeeping that restores what was already true, and the orchestrator runs them
 * unattended. Some change what a merchant can sell: releasing units back to sale, for one. Those are
 * offered as an action beside the finding, so the merchant sees what will change before it does. A
 * site may still choose to run one unattended, per check, through the orchestrator's auto-repair
 * setting, which is off until someone turns it on.
 *
 * Implement this only for a repair that moves units between states and creates or destroys none.
 * A repair that invents or writes off stock belongs to a person, every time, and must not become
 * eligible for unattended running just by declaring this.
 *
 * Adds nothing to {@see DiagnosticCheck}: it is a declaration about when {@see DiagnosticCheck::repair()}
 * may run.
 *
 * @api
 */
interface RepairableOnRequest extends DiagnosticCheck
{
}
