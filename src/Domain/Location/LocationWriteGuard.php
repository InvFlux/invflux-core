<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * A rule an extension adds to what a location may become — a type grammar ("a bin sits in a rack"),
 * say. Every guard sees each create, edit and move after the built-in rules pass, and refuses by
 * throwing; none runs on a store that registers none.
 *
 * A guard checks writes only. It must never refuse a location for what it already is: rows saved
 * before the guard existed stay valid, and listing those that fit no rule is a report, not a refusal.
 *
 * @api
 */
interface LocationWriteGuard
{
    /**
     * @param Location     $proposed the row as it would be saved — path and parent resolved, id null on create
     * @param LocationTree $tree     the store's locations as they stand before the change
     *
     * @throws LocationException with reason {@see LocationException::REFUSED}
     */
    public function check(Location $proposed, LocationTree $tree): void;
}
