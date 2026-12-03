<?php

declare(strict_types=1);

namespace Tests\Domain\Procurement;

use Nandan108\InvFlux\Domain\Procurement\PoLineSort;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PoLineSortTest extends TestCase
{
    public function testTheStoredFormKeepsThePrecedenceAndTheDirections(): void
    {
        $sort = PoLineSort::fromLevels([
            ['key' => 'category', 'desc' => false],
            ['key' => 'sku', 'desc' => true],
        ]);

        self::assertSame('category,-sku', $sort->format());
        self::assertSame(['category', 'sku'], $sort->keys());
    }

    public function testParsingTheStoredFormGivesTheSameLevelsBack(): void
    {
        $sort = PoLineSort::parse('product,-supplier_sku');

        self::assertNotNull($sort);
        self::assertSame(
            [['key' => 'product', 'desc' => false], ['key' => 'supplier_sku', 'desc' => true]],
            $sort->levels,
        );
        self::assertSame('product,-supplier_sku', $sort->format());
    }

    public function testNothingStoredIsNoSort(): void
    {
        self::assertNull(PoLineSort::parse(null));
        self::assertNull(PoLineSort::parse(''));
    }

    /** A damaged row is read as no sort, so the order's read does not fail over it. */
    public function testAStoredValueThatIsNotASortReadsAsNone(): void
    {
        self::assertNull(PoLineSort::parse('product,,sku'));
        self::assertNull(PoLineSort::parse('sku,-sku'));
        self::assertNull(PoLineSort::parse('Product'));
    }

    /**
     * @param list<array{key: string, desc: bool}> $levels
     */
    #[DataProvider('refusedLevels')]
    public function testASortThatCannotBeStoredIsRefused(array $levels): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PoLineSort::fromLevels($levels);
    }

    /** @return iterable<string, array{list<array{key: string, desc: bool}>}> */
    public static function refusedLevels(): iterable
    {
        yield 'no level' => [[]];
        yield 'an empty key' => [[['key' => '', 'desc' => false]]];
        yield 'a key with a separator' => [[['key' => 'sku,product', 'desc' => false]]];
        yield 'a key with the descending mark' => [[['key' => '-sku', 'desc' => false]]];
        yield 'a key named twice' => [[['key' => 'sku', 'desc' => false], ['key' => 'sku', 'desc' => true]]];
        yield 'too long to store' => [array_map(
            static fn (int $i): array => ['key' => 'level_number_'.$i, 'desc' => true],
            range(1, 12),
        )];
    }
}
