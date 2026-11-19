<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

/**
 * Every location of a store, retired ones included, as a tree to walk in memory.
 *
 * A store holds tens to a few thousand locations, so the writers read them all once and answer every
 * structural question here — ancestry, depth, subtree extent, path collisions — rather than one query
 * per level. Walks carry a visited set: rows written outside InvFlux could form a cycle, and a cycle
 * must end a walk, not hang it.
 *
 * @api
 */
final class LocationTree
{
    /** @var array<int, Location> */
    private array $byId = [];

    /** @var array<int, list<int>> children by parent id, 0 for top level, in sort-key order */
    private array $children = [];

    /** @var array<string, int> lower-cased path → id */
    private array $byPath = [];

    /** @param iterable<Location> $locations */
    public function __construct(iterable $locations)
    {
        foreach ($locations as $location) {
            if (null !== $location->id) {
                $this->byId[$location->id] = $location;
            }
        }
        uasort($this->byId, static fn (Location $a, Location $b): int => [$a->sort_key, $a->path] <=> [$b->sort_key, $b->path]);
        foreach ($this->byId as $id => $location) {
            $parent = null !== $location->parent_id && isset($this->byId[$location->parent_id]) ? $location->parent_id : 0;
            $this->children[$parent][] = $id;
            $this->byPath[strtolower($location->path)] = $id;
        }
    }

    public function get(int $id): ?Location
    {
        return $this->byId[$id] ?? null;
    }

    /**
     * Every location, depth-first in sort-key order: each one followed by its sublocations.
     *
     * @return list<Location>
     */
    public function all(): array
    {
        $out = [];
        foreach ($this->walk($this->children[0] ?? []) as $id) {
            $out[] = $this->byId[$id];
        }

        return $out;
    }

    /**
     * The ids directly under a location, or at the top level for null.
     *
     * @return list<int>
     */
    public function childIds(?int $id): array
    {
        return $this->children[$id ?? 0] ?? [];
    }

    /**
     * A location and everything below it, depth-first.
     *
     * @return list<int>
     */
    public function subtreeIds(int $id): array
    {
        return isset($this->byId[$id]) ? $this->walk([$id]) : [];
    }

    /**
     * The given locations and everything below each, once each: what "at this location" matches when
     * a location contains others. Unknown ids are dropped.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function withDescendants(array $ids): array
    {
        $roots = array_values(array_filter($ids, fn (int $id): bool => isset($this->byId[$id])));

        return $this->walk($roots);
    }

    /** Whether `$id` is `$ancestorId` or lies below it. */
    public function isWithin(int $id, int $ancestorId): bool
    {
        $seen = [];
        for ($at = $id; null !== $at && isset($this->byId[$at]) && !isset($seen[$at]); $at = $this->byId[$at]->parent_id) {
            if ($at === $ancestorId) {
                return true;
            }
            $seen[$at] = true;
        }

        return false;
    }

    /** How many levels down a location sits: 1 at the top level. */
    public function depth(int $id): int
    {
        $depth = 0;
        $seen = [];
        for ($at = $id; null !== $at && isset($this->byId[$at]) && !isset($seen[$at]); $at = $this->byId[$at]->parent_id) {
            $seen[$at] = true;
            ++$depth;
        }

        return $depth;
    }

    /** How many levels a location and its sublocations span: 1 for a location with none. */
    public function height(int $id): int
    {
        $base = $this->depth($id);
        $deepest = $base;
        foreach ($this->subtreeIds($id) as $descendant) {
            $deepest = max($deepest, $this->depth($descendant));
        }

        return $deepest - $base + 1;
    }

    /**
     * How many bytes the longest path below a location adds to its own: 0 when it has none. A move or a
     * rename must keep its own path plus this within the budget.
     */
    public function longestSuffixBelow(int $id): int
    {
        $own = \strlen($this->byId[$id]->path ?? '');
        $longest = 0;
        foreach ($this->subtreeIds($id) as $descendant) {
            $longest = max($longest, \strlen($this->byId[$descendant]->path) - $own);
        }

        return $longest;
    }

    /** The location holding a path, compared without case, retired or not. */
    public function findByPath(string $path): ?Location
    {
        $id = $this->byPath[strtolower($path)] ?? null;

        return null === $id ? null : $this->byId[$id];
    }

    /**
     * @param list<int> $roots
     *
     * @return list<int>
     */
    private function walk(array $roots): array
    {
        $out = [];
        $seen = [];
        $stack = array_reverse($roots);
        while ([] !== $stack) {
            $id = array_pop($stack);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $id;
            foreach (array_reverse($this->children[$id] ?? []) as $child) {
                $stack[] = $child;
            }
        }

        return $out;
    }
}
