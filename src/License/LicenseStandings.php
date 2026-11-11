<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\License;

/**
 * Reports how firmly an install holds a SKU.
 *
 * Read by an add-on runtime when two plugins provide the same feature slice, to run the copy the
 * merchant has paid for. Implemented by an adapter's licence gates themselves, so it answers from the
 * same cached licence they decide from, offline included.
 *
 * A separate interface rather than a method on {@see LicenseGate}: that interface is implemented outside
 * this package, and a method added to it would break every implementation.
 *
 * @api
 */
interface LicenseStandings
{
    /** {@see LicenseStanding::None} for a SKU the install does not hold. */
    public function standingOf(string $sku): LicenseStanding;
}
