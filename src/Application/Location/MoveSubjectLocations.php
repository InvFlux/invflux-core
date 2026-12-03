<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Location;

use Nandan108\InvFlux\Domain\Location\LocationRepository;
use Nandan108\InvFlux\Domain\Location\SubjectLocation;
use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * Move products from where they are kept to another location: clearing a shelf onto the next one,
 * or merging two bins. Each move names one product and the location it leaves; all go to one
 * location.
 *
 * For each product, the rule a bulk move follows everywhere:
 *
 * - **Not at the location it leaves** (anymore): left as it is.
 * - **Not yet at the new location:** the new one takes the old one's place in the product's list,
 *   with its note, so the product's order of preference is unchanged.
 * - **Already at the new location:** the old one is dropped. With `$keepNotes`, its note is added
 *   after the new location's own, on a line `$notesFrom` writes (the caller's wording, in the
 *   operator's language; 1 = the path moved from, 2 = its note), shortened with an ellipsis if
 *   together they would run over {@see SubjectLocation::NOTE_MAX_LENGTH}.
 *
 * Only a product's **own** links move: a variation that uses its product's locations has none.
 * Refused before anything is written when the new location is missing or retired. The lists are
 * read and written under one lock ({@see SetSubjectLocations::edit()}), so a move never overwrites
 * a change it did not see.
 *
 * @api
 */
final class MoveSubjectLocations
{
    public function __construct(
        private readonly SetSubjectLocations $set,
        private readonly LocationRepository $locations,
    ) {
    }

    /**
     * @param list<array{subjectId: int, fromId: int}> $moves
     *
     * @return array{moved: int, merged: int, unchanged: int} how many moves took the old location's
     *                                                        place, joined the new one already there,
     *                                                        or found nothing to move
     *
     * @throws LocationException
     */
    public function __invoke(int $toId, array $moves, bool $keepNotes, string $notesFrom = 'Notes from %1$s: %2$s'): array
    {
        $counts = ['moved' => 0, 'merged' => 0, 'unchanged' => 0];
        if ([] === $moves) {
            return $counts;
        }

        $fromIds = array_values(array_unique(array_map(static fn (array $m): int => $m['fromId'], $moves)));
        $locations = $this->locations->byIds(array_values(array_unique([$toId, ...$fromIds])));
        $to = $locations[$toId] ?? throw LocationException::notFound($toId);
        if ($to->isArchived()) {
            throw LocationException::archived($toId, $to->path);
        }

        /** @var array<int, list<int>> $leaving subject → the locations it leaves, in the order given */
        $leaving = [];
        foreach ($moves as $move) {
            $leaving[$move['subjectId']][] = $move['fromId'];
        }

        $this->set->edit(array_keys($leaving), /** @param array<int, list<array{locationId: int, note: ?string}>> $current */ function (array $current) use ($leaving, $toId, $keepNotes, $notesFrom, $locations, &$counts): array {
            $out = [];
            foreach ($leaving as $subjectId => $fromIds) {
                $list = $current[$subjectId] ?? [];
                $changed = false;
                foreach ($fromIds as $fromId) {
                    $at = self::indexOf($list, $fromId);
                    if (null === $at || $fromId === $toId) {
                        ++$counts['unchanged'];
                        continue;
                    }
                    $there = self::indexOf($list, $toId);
                    if (null === $there) {
                        $list[$at] = ['locationId' => $toId, 'note' => $list[$at]['note']];
                        ++$counts['moved'];
                    } else {
                        $fromNote = $list[$at]['note'];
                        $note = null === $fromNote ? '' : trim($fromNote);
                        if ($keepNotes && '' !== $note) {
                            $line = sprintf($notesFrom, $locations[$fromId]->path ?? (string) $fromId, $note);
                            $list[$there]['note'] = self::joined($list[$there]['note'], $line);
                        }
                        array_splice($list, $at, 1);
                        ++$counts['merged'];
                    }
                    $changed = true;
                }
                if ($changed) {
                    $out[$subjectId] = $list;
                }
            }

            return $out;
        });

        return $counts;
    }

    /** @param list<array{locationId: int, note: ?string}> $list */
    private static function indexOf(array $list, int $locationId): ?int
    {
        foreach ($list as $i => $item) {
            if ($item['locationId'] === $locationId) {
                return $i;
            }
        }

        return null;
    }

    /** A note with a line added after a blank line, kept within the note's length. */
    private static function joined(?string $note, string $line): string
    {
        $note = trim($note ?? '');
        $joined = '' === $note ? $line : $note."\n\n".$line;

        return mb_strlen($joined) <= SubjectLocation::NOTE_MAX_LENGTH
            ? $joined
            : mb_substr($joined, 0, SubjectLocation::NOTE_MAX_LENGTH - 1).'…';
    }
}
