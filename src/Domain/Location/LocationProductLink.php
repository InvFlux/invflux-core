<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * One product linked to a location, as the location's own list shows it: which product, at which of
 * the listed locations, and the link's rank and note.
 *
 * @api
 *
 * @psalm-immutable
 */
final class LocationProductLink
{
    public function __construct(
        public readonly int $subjectId,
        public readonly int $locationId,
        public readonly string $path,
        public readonly int $rank,
        public readonly ?string $note,
    ) {
    }
}
