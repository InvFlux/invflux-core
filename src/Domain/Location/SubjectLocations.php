<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * Where one product is usually kept: its locations in rank order, and whether they are its own or its
 * parent product's.
 *
 * `inherited` is true for a variation with no location of its own, whose links are then its parent's;
 * the rule takes all or nothing, so a variation with even one link of its own shows only its own.
 *
 * @api
 *
 * @psalm-immutable
 */
final class SubjectLocations
{
    /** @param list<LocationLink> $links in rank order */
    public function __construct(
        public readonly int $subjectId,
        public readonly array $links,
        public readonly bool $inherited = false,
    ) {
    }

    /**
     * The first preferred location still in use: what a walk stops at and a receipt line shows.
     * A retired location keeps its links but is never preferred.
     */
    public function preferred(): ?LocationLink
    {
        foreach ($this->links as $link) {
            if (!$link->archived) {
                return $link;
            }
        }

        return null;
    }
}
