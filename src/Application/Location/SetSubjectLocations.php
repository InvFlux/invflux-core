<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Location;

use Nandan108\Attrecord\RecordSet;
use Nandan108\InvFlux\Contracts\Inventory\TransactionalStore;
use Nandan108\InvFlux\Domain\Location\LocationRepository;
use Nandan108\InvFlux\Domain\Location\SubjectLocation;
use Nandan108\InvFlux\Domain\Subject\Subject;
use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * Say where products are kept: for each subject, its complete list of locations, first preferred
 * first, each with an optional note. The list replaces the subject's own links; an empty list removes
 * them all, which for a variation means it is kept where its parent product is again.
 *
 * **The order of the list is the rank**, so ranks always run 1..n. Pairs the subject already had are
 * updated in place, not deleted and re-inserted, so anything keyed to a pair survives a re-ranking;
 * only pairs left out of the new list are deleted.
 *
 * Refused for the whole call, before anything is written: an unknown subject or location; a location
 * listed twice for one subject; more than {@see MAX_LINKS} for one subject; a note over
 * {@see SubjectLocation::NOTE_MAX_LENGTH}; and a retired location the subject did not already have — a
 * retired location may keep its place in a list, never join one.
 *
 * Writes are serialized by one advisory lock, as location writes are: they are occasional, and two
 * concurrent replacements of one subject's list would otherwise interleave their ranks.
 *
 * @api
 */
final class SetSubjectLocations
{
    public const LOCK = 'invflux_subject_locations';

    /** A guard against runaway input; a product kept in more places than this has no "usual" place. */
    public const MAX_LINKS = 20;

    public function __construct(
        private readonly LocationRepository $locations,
        private readonly TransactionalStore $store,
    ) {
    }

    /**
     * @param array<int, list<array{locationId: int, note?: ?string}>> $bySubject subject id → its locations, first preferred first
     *
     * @throws LocationException
     */
    public function __invoke(array $bySubject): void
    {
        if ([] === $bySubject) {
            return;
        }
        $wanted = self::normalized($bySubject);

        $this->store->withAdvisoryLock(
            self::LOCK,
            SaveLocation::LOCK_TIMEOUT_SECONDS,
            fn () => $this->store->transactional(fn () => $this->apply($wanted)),
        );
    }

    /**
     * @param array<int, list<array{locationId: int, note: ?string}>> $wanted
     */
    private function apply(array $wanted): void
    {
        $subjectIds = array_keys($wanted);
        $known = [];
        foreach (Subject::whereIn('id', $subjectIds) as $subject) {
            $known[(int) $subject->id] = true;
        }
        foreach ($subjectIds as $subjectId) {
            isset($known[$subjectId]) || throw LocationException::unknownSubject($subjectId);
        }

        /** @var array<int, array<int, SubjectLocation>> $current subject → location → link */
        $current = [];
        foreach (SubjectLocation::whereIn('subject_id', $subjectIds) as $link) {
            $current[$link->subject_id][$link->location_id] = $link;
        }

        $locationIds = [];
        foreach ($wanted as $items) {
            foreach ($items as $item) {
                $locationIds[$item['locationId']] = $item['locationId'];
            }
        }
        $locations = $this->locations->byIds(array_values($locationIds));

        $rows = [];
        $removed = [];
        foreach ($wanted as $subjectId => $items) {
            $keep = [];
            foreach ($items as $index => $item) {
                $locationId = $item['locationId'];
                $location = $locations[$locationId] ?? throw LocationException::notFound($locationId);
                $link = $current[$subjectId][$locationId] ?? null;
                if (null === $link && $location->isArchived()) {
                    throw LocationException::locationArchived($subjectId, $locationId);
                }
                $link ??= SubjectLocation::newWith(['subject_id' => $subjectId, 'location_id' => $locationId]);
                $link->preference = $index + 1;
                $link->note = $item['note'];
                $rows[] = $link;
                $keep[$locationId] = true;
            }
            foreach (array_keys($current[$subjectId] ?? []) as $locationId) {
                if (!isset($keep[$locationId])) {
                    $removed[] = $subjectId;
                    $removed[] = $locationId;
                }
            }
        }

        if ([] !== $removed) {
            SubjectLocation::deleteWhere(
                sprintf('(`subject_id`, `location_id`) IN (%s)', implode(',', array_fill(0, intdiv(\count($removed), 2), '(?, ?)'))),
                $removed,
            );
        }
        if ([] !== $rows) {
            (new RecordSet($rows))->upsertAll();
        }
    }

    /**
     * Validate the input shape before the lock is taken: duplicates, counts and notes need no read.
     *
     * @param array<int, list<array{locationId: int, note?: ?string}>> $bySubject
     *
     * @return array<int, list<array{locationId: int, note: ?string}>>
     */
    private static function normalized(array $bySubject): array
    {
        $out = [];
        foreach ($bySubject as $subjectId => $items) {
            if (\count($items) > self::MAX_LINKS) {
                throw LocationException::tooManyLinks($subjectId, \count($items), self::MAX_LINKS);
            }
            $seen = [];
            $list = [];
            foreach ($items as $item) {
                $locationId = $item['locationId'];
                if (isset($seen[$locationId])) {
                    throw LocationException::duplicateLink($subjectId, $locationId);
                }
                $seen[$locationId] = true;
                $note = trim($item['note'] ?? '');
                if (mb_strlen($note) > SubjectLocation::NOTE_MAX_LENGTH) {
                    throw LocationException::noteTooLong($subjectId, SubjectLocation::NOTE_MAX_LENGTH);
                }
                $list[] = ['locationId' => $locationId, 'note' => '' === $note ? null : $note];
            }
            $out[$subjectId] = $list;
        }

        return $out;
    }
}
