<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Location;

use Nandan108\Attrecord\RecordSet;
use Nandan108\InvFlux\Contracts\Inventory\TransactionalStore;
use Nandan108\InvFlux\Domain\Location\Location;
use Nandan108\InvFlux\Domain\Location\LocationBlueprint;
use Nandan108\InvFlux\Domain\Location\LocationBuildPlan;
use Nandan108\InvFlux\Domain\Location\LocationCode;
use Nandan108\InvFlux\Domain\Location\LocationRepository;
use Nandan108\InvFlux\Domain\Location\LocationTree;
use Nandan108\InvFlux\Domain\Location\LocationWriteGuard;
use Nandan108\InvFlux\Domain\Location\PlannedLocation;
use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * Create a whole structure of locations in one go — generated from levels (6 aisles × 10 racks × 4
 * shelves) or copied from locations that exist — under a location, or at the top level.
 *
 * **Merged, never duplicated.** A location the structure names that already exists is kept as it is,
 * and what the structure puts below it is added below it; running the same structure twice creates
 * nothing the second time. {@see preview()} answers what a run would do without writing.
 *
 * **All or nothing.** Refused before anything is written, for the whole structure: a missing or
 * retired destination; an existing location on the way that is retired (restore it first); a tree
 * deeper than {@see LocationCode::MAX_DEPTH}; any path over {@see LocationCode::PATH_MAX_LENGTH};
 * more than {@see MAX_NEW} new locations. Each registered {@see LocationWriteGuard} sees every new
 * location before its level is written, and a refusal rolls the run back.
 *
 * Written one level at a time — one batched insert per level, at most
 * {@see LocationCode::MAX_DEPTH} of them — so each level's new ids are known before the level below
 * it names them as parents. Serialized with every other tree write by the same advisory lock.
 *
 * @api
 */
final class BuildLocations
{
    /** A run creates at most this many locations: a guard against a mistyped range. */
    public const MAX_NEW = 2000;

    /** @var list<LocationWriteGuard>|null listed once, on first use, as {@see SaveLocation} does */
    private ?array $guardList = null;

    /** @param iterable<LocationWriteGuard> $guards */
    public function __construct(
        private readonly LocationRepository $locations,
        private readonly TransactionalStore $store,
        private readonly iterable $guards = [],
    ) {
    }

    /**
     * What building would do now, written nowhere.
     *
     * @param list<LocationBlueprint> $blueprints
     *
     * @throws LocationException
     */
    public function preview(?int $parentId, array $blueprints): LocationBuildPlan
    {
        return $this->plan($this->locations->tree(), $parentId, $blueprints)[0];
    }

    /**
     * @param list<LocationBlueprint> $blueprints
     *
     * @throws LocationException
     */
    public function __invoke(?int $parentId, array $blueprints): LocationBuildPlan
    {
        return $this->store->withAdvisoryLock(
            SaveLocation::LOCK,
            SaveLocation::LOCK_TIMEOUT_SECONDS,
            fn (): LocationBuildPlan => $this->store->transactional(function () use ($parentId, $blueprints): LocationBuildPlan {
                $tree = $this->locations->tree();
                [$plan, $new] = $this->plan($tree, $parentId, $blueprints);
                $this->write($tree, $parentId, $new);

                return $plan;
            }),
        );
    }

    /**
     * @param list<LocationBlueprint> $blueprints
     *
     * @return array{0: LocationBuildPlan, 1: array<int, list<array{path: string, parentPath: ?string, blueprint: LocationBlueprint}>>}
     *                                                                                                                                  the plan, and the new locations by depth
     */
    private function plan(LocationTree $tree, ?int $parentId, array $blueprints): array
    {
        $parentPath = null;
        $baseDepth = 0;
        if (null !== $parentId) {
            $parent = $tree->get($parentId) ?? throw LocationException::notFound($parentId);
            if ($parent->isArchived()) {
                throw LocationException::parentArchived($parentId);
            }
            $parentPath = $parent->path;
            $baseDepth = $tree->depth($parentId);
        }

        $state = ['rows' => [], 'new' => [], 'newCount' => 0, 'existingCount' => 0, 'planned' => []];
        $this->visit($blueprints, $parentPath, 1, $tree, $baseDepth, $state);

        return [new LocationBuildPlan($state['rows'], $state['newCount'], $state['existingCount']), $state['new']];
    }

    /**
     * Walk the blueprints under `$under`, depth-first, recording each location they cover.
     *
     * @param list<LocationBlueprint>                                                                                                                                                                            $nodes
     * @param array{rows: list<PlannedLocation>, new: array<int, list<array{path: string, parentPath: ?string, blueprint: LocationBlueprint}>>, newCount: int, existingCount: int, planned: array<string, true>} $state
     *
     * @param-out array{rows: list<PlannedLocation>, new: array<int, list<array{path: string, parentPath: ?string, blueprint: LocationBlueprint}>>, newCount: int, existingCount: int, planned: array<string, true>} $state
     */
    private function visit(array $nodes, ?string $under, int $depth, LocationTree $tree, int $baseDepth, array &$state): void
    {
        foreach ($nodes as $node) {
            $path = LocationCode::path($under, $node->code);
            $key = strtolower($path);
            if ($baseDepth + $depth > LocationCode::MAX_DEPTH) {
                throw LocationException::tooDeep($baseDepth + $depth, LocationCode::MAX_DEPTH);
            }
            if (\strlen($path) > LocationCode::PATH_MAX_LENGTH) {
                throw LocationException::pathTooLong($path, \strlen($path), LocationCode::PATH_MAX_LENGTH);
            }
            $existing = $tree->findByPath($path);
            // A path two sources share is planned once; what each puts below it is merged.
            if (!isset($state['planned'][$key])) {
                $state['planned'][$key] = true;
                if (null !== $existing) {
                    if ($existing->isArchived()) {
                        throw LocationException::archived((int) $existing->id, $existing->path);
                    }
                    $state['rows'][] = new PlannedLocation($existing->path, $depth, true, (int) $existing->id, $existing->name);
                    ++$state['existingCount'];
                } else {
                    $state['rows'][] = new PlannedLocation($path, $depth, false, null, $node->name);
                    $state['new'][$depth][] = ['path' => $path, 'parentPath' => $under, 'blueprint' => $node];
                    if (++$state['newCount'] > self::MAX_NEW) {
                        throw LocationException::tooMany($state['newCount'], self::MAX_NEW);
                    }
                }
            }
            // Below an existing location, its own spelling of the path is the parent of what follows.
            $this->visit($node->children, $existing->path ?? $path, $depth + 1, $tree, $baseDepth, $state);
        }
    }

    /** @param array<int, list<array{path: string, parentPath: ?string, blueprint: LocationBlueprint}>> $new */
    private function write(LocationTree $tree, ?int $parentId, array $new): void
    {
        /** @var array<string, int> $idByPath lower-cased path → id, for the levels already written */
        $idByPath = [];
        ksort($new);
        $now = new \DateTimeImmutable();
        foreach ($new as $depth => $level) {
            $records = [];
            foreach ($level as $item) {
                $parent = null === $item['parentPath']
                    ? $parentId
                    : ($idByPath[strtolower($item['parentPath'])] ?? $tree->findByPath($item['parentPath'])?->id);
                if (1 !== $depth && null === $parent) {
                    // The plan put this below a location it also creates; that one is written first.
                    throw new \LogicException("No parent written for {$item['path']}.");
                }
                $record = Location::newWith([
                    'parent_id'   => $parent,
                    'code'        => $item['blueprint']->code,
                    'name'        => $item['blueprint']->name,
                    'description' => $item['blueprint']->description,
                    'path'        => $item['path'],
                    'sort_key'    => LocationCode::sortKey($item['path']),
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
                foreach ($this->guards() as $guard) {
                    $guard->check($record, $tree);
                }
                $records[] = $record;
            }
            (new RecordSet($records))->insertAll();
            foreach ($records as $record) {
                $idByPath[strtolower($record->path)] = (int) $record->id;
            }
        }
    }

    /** @return list<LocationWriteGuard> */
    private function guards(): array
    {
        if (null === $this->guardList) {
            $this->guardList = [];
            foreach ($this->guards as $guard) {
                $this->guardList[] = $guard;
            }
        }

        return $this->guardList;
    }
}
