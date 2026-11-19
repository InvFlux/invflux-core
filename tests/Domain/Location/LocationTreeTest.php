<?php

declare(strict_types=1);

namespace Tests\Domain\Location;

use Nandan108\InvFlux\Domain\Location\Location;
use Nandan108\InvFlux\Domain\Location\LocationCode;
use Nandan108\InvFlux\Domain\Location\LocationTree;
use Nandan108\InvFlux\Exceptions\LocationException;
use PHPUnit\Framework\TestCase;

/**
 * The structural questions the location writers ask, answered in memory: order, ancestry, extent —
 * and the code and sort-key rules they rest on.
 */
final class LocationTreeTest extends TestCase
{
    public function testSortKeyPadsDigitRunsLowersCaseAndJoinsLevelsWithASpace(): void
    {
        self::assertSame('zb a0000000003 r0000000008', LocationCode::sortKey('zB/a3/r08'));
        self::assertSame(LocationCode::sortKey('r8'), LocationCode::sortKey('r008'), 'leading zeros do not change the order');
        self::assertLessThan(0, strcmp(LocationCode::sortKey('r4'), LocationCode::sortKey('r10')));
    }

    /** A subtree's keys are rewritten by swapping a prefix, which holds only if the transform works level by level. */
    public function testTheKeyOfAPathsPrefixIsAPrefixOfItsKey(): void
    {
        self::assertStringStartsWith(LocationCode::sortKey('zb/a3').' ', LocationCode::sortKey('zb/a3/r08'));
    }

    public function testCodesAreTrimmedAndRefusedOutsideTheAlphabet(): void
    {
        self::assertSame('r08', LocationCode::valid('  r08 '));
        self::assertSame('A.3_b-c', LocationCode::valid('A.3_b-c'));
        foreach (['a/b' => LocationException::INVALID_CODE, '.a' => LocationException::INVALID_CODE, 'a b' => LocationException::INVALID_CODE, '' => LocationException::EMPTY_CODE] as $code => $reason) {
            try {
                LocationCode::valid($code);
                self::fail("Expected \"{$code}\" to be refused.");
            } catch (LocationException $e) {
                self::assertSame($reason, $e->reason());
            }
        }
    }

    public function testAllWalksDepthFirstInSortKeyOrder(): void
    {
        $tree = self::tree([[1, null, 'zb'], [2, 1, 'r10'], [3, 1, 'r4'], [4, null, 'za'], [5, 3, 'l1']]);

        self::assertSame(['za', 'zb', 'zb/r4', 'zb/r4/l1', 'zb/r10'], array_map(static fn (Location $l): string => $l->path, $tree->all()));
        self::assertSame([3, 2], $tree->childIds(1));
        self::assertSame([4, 1], $tree->childIds(null));
    }

    public function testAncestryDepthHeightAndSuffix(): void
    {
        $tree = self::tree([[1, null, 'zb'], [2, 1, 'a3'], [3, 2, 'rack12'], [4, 1, 'a4']]);

        self::assertTrue($tree->isWithin(3, 1));
        self::assertTrue($tree->isWithin(1, 1));
        self::assertFalse($tree->isWithin(1, 3));
        self::assertSame(3, $tree->depth(3));
        self::assertSame(3, $tree->height(1));
        self::assertSame(1, $tree->height(4));
        self::assertSame(\strlen('/a3/rack12'), $tree->longestSuffixBelow(1));
        self::assertSame(0, $tree->longestSuffixBelow(4));
        self::assertSame([2, 3, 1, 4], $tree->withDescendants([2, 1, 99]), 'each once, an unknown id dropped');
        self::assertSame(2, $tree->findByPath('ZB/A3')?->id);
    }

    /** Rows written outside InvFlux could loop; a walk must end, not hang. */
    public function testACycleInTheRowsEndsTheWalks(): void
    {
        $tree = self::tree([[1, 2, 'a'], [2, 1, 'b']]);

        self::assertSame([1, 2], $tree->subtreeIds(1));
        self::assertSame(2, $tree->depth(1));
        self::assertFalse($tree->isWithin(1, 3));
    }

    /** @param list<array{int, ?int, string}> $rows id, parent id, code */
    private static function tree(array $rows): LocationTree
    {
        $codes = [];
        foreach ($rows as [$id, , $code]) {
            $codes[$id] = $code;
        }
        $parents = array_column($rows, 1, 0);
        $locations = [];
        foreach ($rows as [$id, $parentId, $code]) {
            $path = $code;
            $seen = [$id => true];
            for ($at = $parentId; null !== $at && !isset($seen[$at]); $at = $parents[$at] ?? null) {
                $seen[$at] = true;
                $path = $codes[$at].'/'.$path;
            }
            $location = new Location();
            $location->id = $id;
            $location->parent_id = $parentId;
            $location->code = $code;
            $location->path = $path;
            $location->sort_key = LocationCode::sortKey($path);
            $locations[] = $location;
        }

        return new LocationTree($locations);
    }
}
