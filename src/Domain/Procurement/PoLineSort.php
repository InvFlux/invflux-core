<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Procurement;

/**
 * The sort a purchase order's lines were last placed by: an ordered list of levels, the first
 * deciding and each later one breaking the ties the earlier ones leave.
 *
 * The order itself is not derived from this. Applying a sort renumbers the lines' positions, and
 * the positions are what every read follows, so a document already sent keeps the order the supplier
 * received even after a product is renamed. This is remembered so the sort can be shown and applied
 * again, for instance once lines have been added after it.
 *
 * Stored compactly as a comma-separated list of keys, a leading `-` marking a descending level:
 * `product,-sku`. A list rather than a key-to-direction map, because the precedence is the list's
 * order and a map's key order is not reliably kept by every store. Which keys exist is the caller's
 * vocabulary; this only checks their shape.
 *
 * @api
 */
final class PoLineSort
{
    /** The stored form's width: `invflux_pos.line_sort` is a `VARCHAR(160)`. */
    public const MAX_LENGTH = 160;

    /**
     * @param non-empty-list<array{key: non-empty-string, desc: bool}> $levels
     */
    private function __construct(public readonly array $levels)
    {
    }

    /**
     * @param list<array{key: string, desc: bool}> $levels
     *
     * @throws \InvalidArgumentException on no level, a malformed key, a key named twice, or a sort
     *                                   too long to store
     */
    public static function fromLevels(array $levels): self
    {
        if ([] === $levels) {
            throw new \InvalidArgumentException('A line sort needs at least one level.');
        }
        $seen = [];
        $clean = [];
        foreach ($levels as $level) {
            $key = $level['key'];
            if ('' === $key || 1 !== preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a line sort key.', $key));
            }
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException(sprintf('The line sort names "%s" twice.', $key));
            }
            $seen[$key] = true;
            $clean[] = ['key' => $key, 'desc' => $level['desc']];
        }
        $sort = new self($clean);
        if (\strlen($sort->format()) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException('The line sort is too long to store.');
        }

        return $sort;
    }

    /**
     * The sort a stored value names; null for none, and for a value that is not a sort (a damaged
     * row is read as no sort rather than failing the order's read).
     */
    public static function parse(?string $stored): ?self
    {
        if (null === $stored || '' === $stored) {
            return null;
        }
        $levels = [];
        foreach (explode(',', $stored) as $part) {
            $desc = str_starts_with($part, '-');
            $levels[] = ['key' => $desc ? substr($part, 1) : $part, 'desc' => $desc];
        }
        try {
            return self::fromLevels($levels);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** The stored form: `product,-sku`. */
    public function format(): string
    {
        return implode(',', array_map(
            static fn (array $level): string => ($level['desc'] ? '-' : '').$level['key'],
            $this->levels,
        ));
    }

    /** @return list<non-empty-string> */
    public function keys(): array
    {
        return array_column($this->levels, 'key');
    }
}
