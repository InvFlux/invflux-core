<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Location;

use Nandan108\Attrecord\RecordSet;
use Nandan108\InvFlux\Contracts\Inventory\TransactionalStore;
use Nandan108\InvFlux\Domain\Location\Location;
use Nandan108\InvFlux\Domain\Location\LocationCode;
use Nandan108\InvFlux\Domain\Location\LocationRepository;
use Nandan108\InvFlux\Domain\Location\LocationTree;
use Nandan108\InvFlux\Domain\Location\LocationWriteGuard;
use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * Create a location, or change one: its code, name, description, or parent — a rename and a move are
 * both this.
 *
 * A changed code or parent changes the path of the location and of everything below it, so the
 * subtree's paths and sort keys are rewritten in the same transaction. Nothing else moves: product
 * links and printed label barcodes key on the id.
 *
 * Refused, before anything is written: a code that breaks {@see LocationCode}'s rules; a parent that
 * is missing, retired, or the location itself or one of its sublocations; a path another location
 * already holds, retired ones included, compared without case; a tree deeper than
 * {@see LocationCode::MAX_DEPTH}; and a path, or any path below it, over
 * {@see LocationCode::PATH_MAX_LENGTH}. A retired location is restored before it is changed. Then each
 * registered {@see LocationWriteGuard} has its say.
 *
 * Location writes are serialized by one advisory lock: they are an administrator's occasional edits,
 * and every rule above reads the whole tree, so a lock per row would protect nothing those rules need.
 *
 * @api
 */
final class SaveLocation
{
    public const LOCK = 'invflux_locations';

    /** The container tag an extension puts its {@see LocationWriteGuard} services under. */
    public const GUARD_TAG = 'invflux.location_write_guard';

    public const LOCK_TIMEOUT_SECONDS = 10;

    /** @var list<LocationWriteGuard>|null the guards as a list, taken once on first use */
    private ?array $guardList = null;

    /**
     * @param iterable<LocationWriteGuard> $guards a container's tagged services arrive as a one-shot
     *                                             generator, and this service outlives one save, so
     *                                             they are listed once, on first use, and kept
     */
    public function __construct(
        private readonly LocationRepository $locations,
        private readonly TransactionalStore $store,
        private readonly iterable $guards = [],
    ) {
    }

    /**
     * @param int|null $id       the location to change; null creates one
     * @param int|null $parentId null for a top-level location
     *
     * @throws LocationException
     */
    public function __invoke(
        ?int $id,
        ?int $parentId,
        string $code,
        ?string $name = null,
        ?string $description = null,
    ): Location {
        $code = LocationCode::valid($code);
        $name = LocationCode::validName($name);
        $description = null === $description || '' === trim($description) ? null : trim($description);

        return $this->store->withAdvisoryLock(
            self::LOCK,
            self::LOCK_TIMEOUT_SECONDS,
            fn (): Location => $this->store->transactional(
                fn (): Location => $this->save($id, $parentId, $code, $name, $description),
            ),
        );
    }

    private function save(?int $id, ?int $parentId, string $code, ?string $name, ?string $description): Location
    {
        $tree = $this->locations->tree();

        $existing = null;
        if (null !== $id) {
            $existing = $tree->get($id) ?? throw LocationException::notFound($id);
            if ($existing->isArchived()) {
                throw LocationException::archived($id);
            }
        }

        $parentPath = null;
        if (null !== $parentId) {
            $parent = $tree->get($parentId) ?? throw LocationException::notFound($parentId);
            if ($parent->isArchived()) {
                throw LocationException::parentArchived($parentId);
            }
            if (null !== $id && $tree->isWithin($parentId, $id)) {
                throw LocationException::cycle($id, $parentId);
            }
            $parentPath = $parent->path;
        }

        $path = LocationCode::path($parentPath, $code);
        $holder = $tree->findByPath($path);
        if (null !== $holder && $holder->id !== $id) {
            throw LocationException::pathTaken($holder->path, (int) $holder->id, $holder->isArchived());
        }

        $depth = (null === $parentId ? 0 : $tree->depth($parentId)) + (null === $id ? 1 : $tree->height($id));
        if ($depth > LocationCode::MAX_DEPTH) {
            throw LocationException::tooDeep($depth, LocationCode::MAX_DEPTH);
        }
        $length = \strlen($path) + (null === $id ? 0 : $tree->longestSuffixBelow($id));
        if ($length > LocationCode::PATH_MAX_LENGTH) {
            throw LocationException::pathTooLong($path, $length, LocationCode::PATH_MAX_LENGTH);
        }

        $sortKey = LocationCode::sortKey($path);
        $proposed = Location::newWith([
            'id'          => $id,
            'parent_id'   => $parentId,
            'code'        => $code,
            'name'        => $name,
            'description' => $description,
            'path'        => $path,
            'sort_key'    => $sortKey,
        ]);
        if (null === $this->guardList) {
            $this->guardList = [];
            foreach ($this->guards as $guard) {
                $this->guardList[] = $guard;
            }
        }
        foreach ($this->guardList as $guard) {
            $guard->check($proposed, $tree);
        }

        if (null === $existing) {
            return $proposed->save();
        }

        $oldPath = $existing->path;
        $existing->parent_id = $parentId;
        $existing->code = $code;
        $existing->name = $name;
        $existing->description = $description;
        $existing->path = $path;
        $existing->sort_key = $sortKey;
        $existing->save();

        if ($oldPath !== $path) {
            $this->rewriteBelow($tree, (int) $existing->id, $oldPath, $path);
        }

        return $existing;
    }

    /**
     * Swap the old path prefix for the new one throughout the subtree, in one batched write. The new
     * path was checked free, so no path below it exists and the batch cannot collide with another row.
     */
    private function rewriteBelow(LocationTree $tree, int $id, string $oldPath, string $newPath): void
    {
        $rows = [];
        $prefixLength = \strlen($oldPath);
        foreach ($tree->subtreeIds($id) as $descendantId) {
            if ($descendantId === $id) {
                continue;
            }
            $row = $tree->get($descendantId);
            if (null === $row) {
                continue;
            }
            $row->path = $newPath.substr($row->path, $prefixLength);
            $row->sort_key = LocationCode::sortKey($row->path);
            $rows[] = $row;
        }
        if ([] !== $rows) {
            (new RecordSet($rows))->upsertAll();
        }
    }
}
