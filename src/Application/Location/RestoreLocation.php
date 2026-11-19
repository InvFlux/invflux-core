<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Location;

use Nandan108\InvFlux\Contracts\Inventory\TransactionalStore;
use Nandan108\InvFlux\Domain\Location\Location;
use Nandan108\InvFlux\Domain\Location\LocationRepository;
use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * Bring a retired location back, with the sublocations that were retired together with it.
 *
 * "Together" is the shared retirement stamp {@see ArchiveLocation} writes: a sublocation retired on its
 * own, before or after, keeps its stamp and stays retired. A location whose parent is still retired
 * is refused — restore from the top down — so a live location never sits under a retired one.
 *
 * Restoring a live location changes nothing.
 *
 * @api
 */
final class RestoreLocation
{
    public function __construct(
        private readonly LocationRepository $locations,
        private readonly TransactionalStore $store,
    ) {
    }

    /** @throws LocationException */
    public function __invoke(int $id): void
    {
        $this->store->withAdvisoryLock(
            SaveLocation::LOCK,
            SaveLocation::LOCK_TIMEOUT_SECONDS,
            fn () => $this->store->transactional(function () use ($id): void {
                $tree = $this->locations->tree();
                $location = $tree->get($id) ?? throw LocationException::notFound($id);
                $stamp = $location->archived_at;
                if (null === $stamp) {
                    return;
                }
                if (null !== $location->parent_id && true === $tree->get($location->parent_id)?->isArchived()) {
                    throw LocationException::parentArchived($location->parent_id);
                }

                // Compared as text to the microsecond: each row hydrates its own DateTimeImmutable, so
                // identity never holds, and the column keeps exactly this precision.
                $retiredTogether = $stamp->format('Y-m-d H:i:s.u');
                $ids = [];
                foreach ($tree->subtreeIds($id) as $descendantId) {
                    $descendant = $tree->get($descendantId);
                    if ($retiredTogether === $descendant?->archived_at?->format('Y-m-d H:i:s.u')) {
                        $ids[] = $descendantId;
                    }
                }
                Location::updateWhere(
                    ['archived_at' => null],
                    sprintf('`id` IN (%s)', implode(',', array_fill(0, \count($ids), '?'))),
                    $ids,
                );
            }),
        );
    }
}
