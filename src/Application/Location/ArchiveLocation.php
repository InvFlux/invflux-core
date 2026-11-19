<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Location;

use Nandan108\InvFlux\Contracts\Inventory\TransactionalStore;
use Nandan108\InvFlux\Domain\Location\Location;
use Nandan108\InvFlux\Domain\Location\LocationRepository;
use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * Retire a location and everything below it — the only way a location goes. There is no delete.
 *
 * A retired location leaves pickers and filters, but keeps its id, its path and its product links, so
 * a product still lists it (shown as retired) and is never silently left with nowhere. Its sublocations
 * retire with it, stamped with the same moment, which is how {@see RestoreLocation} knows which ones to
 * bring back. A sublocation retired earlier on its own keeps its own stamp and stays retired.
 *
 * Retiring an already retired location changes nothing.
 *
 * @api
 */
final class ArchiveLocation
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
                if ($location->isArchived()) {
                    return;
                }
                $ids = $tree->subtreeIds($id);
                Location::updateWhere(
                    ['archived_at' => new \DateTimeImmutable()],
                    sprintf('`id` IN (%s) AND `archived_at` IS NULL', implode(',', array_fill(0, \count($ids), '?'))),
                    $ids,
                );
            }),
        );
    }
}
