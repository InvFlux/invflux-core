<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * One location a structure covers: its full path, its depth below where the structure is put (1 for
 * the first level), and whether it already exists — in which case it is kept, and what is planned
 * below it is added to it.
 *
 * @api
 *
 * @psalm-immutable
 */
final class PlannedLocation
{
    public function __construct(
        public readonly string $path,
        public readonly int $depth,
        public readonly bool $exists,
        public readonly ?int $existingId = null,
        /** The name it has (existing) or is given (new); null for none. */
        public readonly ?string $name = null,
    ) {
    }
}
