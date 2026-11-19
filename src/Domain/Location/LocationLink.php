<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * One of a product's locations as a reader shows it: the link's rank and note, and enough of the
 * location to display and order it without a second read.
 *
 * @api
 *
 * @psalm-immutable
 */
final class LocationLink
{
    public function __construct(
        public readonly int $locationId,
        public readonly string $path,
        public readonly ?string $name,
        public readonly string $sortKey,
        public readonly int $rank,
        public readonly ?string $note,
        public readonly bool $archived,
    ) {
    }
}
