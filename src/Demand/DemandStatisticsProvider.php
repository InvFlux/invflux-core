<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Demand;

/**
 * Read the demand statistics last computed for a set of subjects.
 *
 * The statistics are a materialized projection, recomputed on a schedule rather than on every
 * movement: a trailing window goes stale by the clock, not by an event, so nothing could invalidate
 * a row precisely. Each result therefore carries its own `computedAt`, and is a planning figure,
 * never an input to a correctness invariant.
 *
 * @api
 */
interface DemandStatisticsProvider
{
    /**
     * @param list<int> $subjectIds
     *
     * @return array<int, DemandStats> keyed by subject id; a subject not yet computed is absent
     */
    public function statsFor(array $subjectIds): array;
}
