<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * Reads of the location tree. Writes go through the use cases in
 * `Nandan108\InvFlux\Application\Location`, which keep paths, ranks and retirement consistent.
 *
 * @api
 */
interface LocationRepository
{
    /** Every location, retired ones included: the writers need them all to keep paths unique. */
    public function tree(): LocationTree;

    /** One location, retired or not. */
    public function find(int $id): ?Location;

    /**
     * Locations by id, retired or not, keyed by id. No N+1.
     *
     * @param list<int> $ids
     *
     * @return array<int, Location>
     */
    public function byIds(array $ids): array;
}
