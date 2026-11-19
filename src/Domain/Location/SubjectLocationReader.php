<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * Where products are usually kept, with the variation rule applied: the one read every consumer
 * uses — the Workbench, receipt lines, pick lists — so the rule lives in one place.
 *
 * A subject's own links win; a subject with none takes its parent's (a variation, its variable
 * product's). Links come in rank order with their location's path, name, sort key and retired flag.
 *
 * @api
 */
interface SubjectLocationReader
{
    /**
     * One answer per requested subject, keyed by subject id. A subject with no location, own or
     * inherited, maps to an empty, non-inherited set; an unknown id is omitted.
     *
     * @param list<int> $subjectIds
     *
     * @return array<int, SubjectLocations>
     */
    public function effectiveFor(array $subjectIds): array;

    /**
     * How many products are linked to each location directly, keyed by location id; a location with
     * none is absent. A variation that inherits its parent's locations is not counted again: its
     * parent's link is the one at the location.
     *
     * @return array<int, int>
     */
    public function countsByLocation(): array;

    /**
     * The products linked directly to any of the given locations, one row per link, ordered by
     * location path, then rank, then subject. As with {@see countsByLocation()}, an inheriting
     * variation appears through its parent.
     *
     * @param list<int> $locationIds
     *
     * @return array{total: int, links: list<LocationProductLink>}
     */
    public function linksAt(array $locationIds, int $limit, int $offset = 0): array;
}
