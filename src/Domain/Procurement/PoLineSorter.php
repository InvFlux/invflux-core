<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Procurement;

/**
 * The order a {@see PoLineSort} puts an order's lines in, from each line's values for the sort's
 * keys. Pure: the caller reads the values (a product's label, its codes, the rank of its category,
 * the walk key of its location) and gets the subject ids back in their new order, ready for
 * {@see PurchaseOrderRepository::placePurchaseOrderLines()}.
 *
 * How two values compare:
 * - text is compared caseless and unaccented ({@see UnicodeFold}), and naturally, so "A9" comes
 *   before "A10";
 * - integers are compared as numbers (a rank);
 * - a missing value (null or blank) sorts last whichever way its level runs, since a line with no
 *   supplier code is not "smaller" than one with a code, only without one.
 *
 * Lines that tie on every level keep the order they came in, so sorting again by the same levels
 * never shuffles them; the caller passes the lines in their current order.
 *
 * @api
 */
final class PoLineSorter
{
    /**
     * @param list<array{subjectId: int, values: array<string, int|string|null>}> $lines in their
     *                                                                                   current order
     *
     * @return list<int> the subject ids, sorted
     */
    public static function order(array $lines, PoLineSort $sort): array
    {
        /** @psalm-var list<array{subjectId: int, index: int, values: list<int|string|null>}> $rows */
        $rows = [];
        foreach ($lines as $index => $line) {
            $values = [];
            foreach ($sort->levels as $level) {
                $values[] = self::comparable($line['values'][$level['key']] ?? null);
            }
            $rows[] = ['subjectId' => $line['subjectId'], 'index' => $index, 'values' => $values];
        }

        usort(
            $rows,
            /**
             * @param array{subjectId: int, index: int, values: list<int|string|null>} $a
             * @param array{subjectId: int, index: int, values: list<int|string|null>} $b
             */
            static function (array $a, array $b) use ($sort): int {
                foreach ($sort->levels as $i => $level) {
                    $x = $a['values'][$i];
                    $y = $b['values'][$i];
                    if (null === $x || null === $y) {
                        // Missing last in either direction, so this is never flipped.
                        $byPresence = (null === $x) <=> (null === $y);
                        if (0 !== $byPresence) {
                            return $byPresence;
                        }
                        continue;
                    }
                    $cmp = \is_int($x) && \is_int($y) ? $x <=> $y : strnatcmp((string) $x, (string) $y);
                    if (0 !== $cmp) {
                        return $level['desc'] ? -$cmp : $cmp;
                    }
                }

                return $a['index'] <=> $b['index'];
            },
        );

        return array_map(static fn (array $row): int => $row['subjectId'], $rows);
    }

    /** Text folded for comparison; null for a missing or blank value. */
    private static function comparable(int | string | null $value): int | string | null
    {
        if (null === $value || \is_int($value)) {
            return $value;
        }
        $folded = UnicodeFold::fold($value);

        return '' === $folded ? null : $folded;
    }
}
