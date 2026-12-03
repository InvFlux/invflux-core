<?php

declare(strict_types=1);

namespace Tests\Domain\Procurement;

use Nandan108\InvFlux\Domain\Procurement\PoLineSort;
use Nandan108\InvFlux\Domain\Procurement\PoLineSorter;
use PHPUnit\Framework\TestCase;

final class PoLineSorterTest extends TestCase
{
    public function testTheFirstLevelDecidesAndTheNextBreaksItsTies(): void
    {
        $lines = [
            self::line(1, ['category' => 2, 'sku' => 'B']),
            self::line(2, ['category' => 1, 'sku' => 'Z']),
            self::line(3, ['category' => 2, 'sku' => 'A']),
        ];

        self::assertSame([2, 3, 1], self::sorted($lines, 'category,sku'));
        self::assertSame([2, 1, 3], self::sorted($lines, 'category,-sku'));
        self::assertSame([1, 3, 2], self::sorted($lines, '-category,-sku'));
    }

    public function testTextComparesCaselessUnaccentedAndNaturally(): void
    {
        $lines = [
            self::line(1, ['product' => 'Écharpe']),
            self::line(2, ['product' => 'bonnet']),
            self::line(3, ['product' => 'Gant A10']),
            self::line(4, ['product' => 'gant a9']),
            self::line(5, ['product' => 'Echarpe courte']),
        ];

        self::assertSame([2, 1, 5, 4, 3], self::sorted($lines, 'product'));
    }

    /** A line with no supplier code is not "smaller" than one with a code, only without one. */
    public function testAMissingValueSortsLastWhicheverWayTheLevelRuns(): void
    {
        $lines = [
            self::line(1, ['supplier_sku' => null]),
            self::line(2, ['supplier_sku' => 'S-2']),
            self::line(3, ['supplier_sku' => '  ']),
            self::line(4, ['supplier_sku' => 'S-1']),
        ];

        self::assertSame([4, 2, 1, 3], self::sorted($lines, 'supplier_sku'));
        self::assertSame([2, 4, 1, 3], self::sorted($lines, '-supplier_sku'));
    }

    /** Ties keep the order the lines came in, so sorting again by the same levels shuffles nothing. */
    public function testLinesThatTieKeepTheirCurrentOrder(): void
    {
        $lines = [
            self::line(9, ['category' => 1]),
            self::line(4, ['category' => 1]),
            self::line(7, ['category' => 0]),
            self::line(1, []),
        ];

        self::assertSame([7, 9, 4, 1], self::sorted($lines, 'category'));
        self::assertSame([9, 4, 7, 1], self::sorted($lines, '-category'));
    }

    /** A location's walk key is padded already; comparing it as text keeps r4 < r08 < r10. */
    public function testALocationWalkKeySortsInWalkOrder(): void
    {
        $lines = [
            self::line(1, ['location' => 'a 0000000010']),
            self::line(2, ['location' => 'a 0000000004']),
            self::line(3, ['location' => 'a 0000000008']),
        ];

        self::assertSame([2, 3, 1], self::sorted($lines, 'location'));
    }

    /**
     * @param array<string, int|string|null> $values
     *
     * @return array{subjectId: int, values: array<string, int|string|null>}
     */
    private static function line(int $subjectId, array $values): array
    {
        return ['subjectId' => $subjectId, 'values' => $values];
    }

    /**
     * @param list<array{subjectId: int, values: array<string, int|string|null>}> $lines
     *
     * @return list<int>
     */
    private static function sorted(array $lines, string $stored): array
    {
        $sort = PoLineSort::parse($stored);
        self::assertNotNull($sort);

        return PoLineSorter::order($lines, $sort);
    }
}
