<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * What building a structure would do, or did: every location it covers in tree order, which of them
 * are new and which already exist (and are kept as they are), and the two counts.
 *
 * @api
 *
 * @psalm-immutable
 */
final class LocationBuildPlan
{
    /** @param list<PlannedLocation> $rows */
    public function __construct(
        public readonly array $rows,
        public readonly int $newCount,
        public readonly int $existingCount,
    ) {
    }
}
