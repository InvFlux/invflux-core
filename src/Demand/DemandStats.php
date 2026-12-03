<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Demand;

/**
 * How fast one subject sells, measured over a trailing window and corrected for the time it could
 * not be sold.
 *
 * Facts only, never presentation: what the row shows (a figure, or a dash and why) depends on
 * settings and on live stock, and is decided by whoever reads it.
 *
 * - **observedDays** is the window clipped to the subject's first ledger movement: a product that
 *   did not exist yet was neither in stock nor out of it.
 * - **exposureDays** is the part of that during which stock was for sale (`atp > 0`). Days out of
 *   stock are `observedDays − exposureDays`.
 * - **netDemand** is bookings minus reversals in the window, by each movement type's declared
 *   demand sign; it can be negative when returns exceed bookings.
 * - **mu** (sales per day) is `netDemand / exposureDays`: null only when the subject was never for
 *   sale in the window, `0` when it was and nothing sold. It is not clamped.
 * - **lastDemandAt** is the latest booking at any age, not only in the window: it tells a seasonal
 *   trough (sold recently, nothing in the window) from stock that does not sell.
 *
 * The remaining fields belong to estimators an add-on may compute from the same scan; the base
 * install leaves them null.
 *
 * @api
 */
final class DemandStats
{
    public function __construct(
        public readonly int $subjectId,
        public readonly int $windowDays,
        public readonly float $observedDays,
        public readonly float $exposureDays,
        public readonly int $netDemand,
        public readonly ?float $mu,
        public readonly ?\DateTimeImmutable $lastDemandAt,
        public readonly \DateTimeImmutable $computedAt,
        public readonly ?float $sigmaD = null,
        public readonly ?int $demandEvents = null,
        public readonly ?float $cvSquared = null,
        public readonly ?float $muShortWindow = null,
    ) {
    }

    /** Days in the window the subject existed but had nothing for sale. */
    public function daysOutOfStock(): float
    {
        return max(0.0, $this->observedDays - $this->exposureDays);
    }

    /** Share of the observed window it was for sale; null when nothing was observed. */
    public function inStockFraction(): ?float
    {
        return $this->observedDays > 0.0 ? $this->exposureDays / $this->observedDays : null;
    }
}
