<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * A location to create, with what goes below it: the input to
 * {@see \Nandan108\InvFlux\Application\Location\BuildLocations}, whether it was generated from levels
 * or copied from locations that already exist.
 *
 * Paths are not decided here — they depend on where the blueprint is put — so a blueprint holds codes
 * only, and one set of children may be shared by every node of a level (a cartesian product of 6 aisles
 * × 10 racks holds the 10 racks once).
 *
 * @api
 *
 * @psalm-immutable
 */
final class LocationBlueprint
{
    /** @param list<LocationBlueprint> $children */
    public function __construct(
        public readonly string $code,
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly array $children = [],
    ) {
    }

    /**
     * The cartesian product of the levels: every code of the first, each holding every code of the
     * second, and so on down, each named as its level names it. Refused before anything is built when it would hold more than `$max`
     * locations in all.
     *
     * @param non-empty-list<LocationLevel> $levels
     *
     * @return list<self>
     *
     * @throws LocationException
     */
    public static function fromLevels(array $levels, int $max): array
    {
        $total = 0;
        $width = 1;
        foreach ($levels as $level) {
            $width *= \count($level->codes);
            $total += $width;
            if ($total > $max) {
                throw LocationException::tooMany($total, $max);
            }
        }

        $children = [];
        foreach (array_reverse($levels) as $level) {
            $children = array_map(
                static fn (string $code, ?string $name): self => new self($code, $name, null, $children),
                $level->codes,
                $level->names,
            );
        }

        return $children;
    }

    /**
     * Copies of existing locations, each with what lies below it — codes, names and descriptions; never
     * the products kept there, since a product is not kept in both places. Retired locations below a
     * source are left out.
     *
     * Refused when a source is missing or retired, or when the destination is a source or lies below
     * one. A source below another source is copied once, with its ancestor.
     *
     * @param list<int> $sourceIds
     *
     * @return list<self>
     *
     * @throws LocationException
     */
    public static function copyOf(LocationTree $tree, array $sourceIds, ?int $destinationId): array
    {
        $sources = [];
        foreach (array_values(array_unique($sourceIds)) as $id) {
            $location = $tree->get($id) ?? throw LocationException::notFound($id);
            if ($location->isArchived()) {
                throw LocationException::archived($id, $location->path);
            }
            if (null !== $destinationId && $tree->isWithin($destinationId, $id)) {
                throw LocationException::cycle($id, $destinationId);
            }
            $sources[$id] = $location;
        }
        // Drop a source already inside another one: it travels with its ancestor.
        $roots = array_filter(
            $sources,
            static function (Location $l) use ($sources, $tree): bool {
                foreach (array_keys($sources) as $other) {
                    if ($other !== $l->id && $tree->isWithin((int) $l->id, $other)) {
                        return false;
                    }
                }

                return true;
            },
        );

        $copy = static function (Location $l) use ($tree, &$copy): self {
            $children = [];
            foreach ($tree->childIds((int) $l->id) as $childId) {
                $child = $tree->get($childId);
                if (null !== $child && !$child->isArchived()) {
                    /** @var self $copied */
                    $copied = $copy($child);
                    $children[] = $copied;
                }
            }

            return new self($l->code, $l->name, $l->description, $children);
        };

        return array_values(array_map($copy, $roots));
    }
}
