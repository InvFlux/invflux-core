<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\License;

/**
 * How firmly a SKU is held on an install, in the three classes that decide which of two plugins runs
 * a feature they both provide.
 *
 * Coarser than {@see LicenseState} on purpose: when two paid plugins carry the same feature, the
 * question is only whether the merchant has paid for one of them, is evaluating it, or holds nothing.
 * A paid copy runs ahead of one on trial, so a lapsed trial never switches off a plugin the merchant
 * bought; within a class the newer copy runs.
 *
 * @api
 */
enum LicenseStanding: string
{
    /** Paid for; the features run, including through a grace period, a cancellation term or a freeze. */
    case Paid = 'paid';

    /** An evaluation nobody has paid for yet. */
    case Provisional = 'provisional';

    /** Nothing entitles the features: revoked, never held, or no licence on the install. */
    case None = 'none';

    /**
     * The standing a licence state gives.
     *
     * By state alone, like a gate's own decisions: dates are the licence server's to apply, by
     * re-issuing the licence in a different state (an ended trial comes back revoked), so reading them
     * here could only disagree with what the gate allows.
     */
    public static function fromState(LicenseState $state): self
    {
        return match ($state) {
            LicenseState::Active, LicenseState::Lapsed, LicenseState::Canceled, LicenseState::Frozen => self::Paid,
            LicenseState::Trial                                                                      => self::Provisional,
            LicenseState::Revoked                                                                    => self::None,
        };
    }

    /** Ascending strength, for ordering: none < provisional < paid. */
    public function rank(): int
    {
        return match ($this) {
            self::None        => 0,
            self::Provisional => 1,
            self::Paid        => 2,
        };
    }
}
