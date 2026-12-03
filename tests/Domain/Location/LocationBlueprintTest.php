<?php

declare(strict_types=1);

namespace Tests\Domain\Location;

use Nandan108\InvFlux\Domain\Location\Location;
use Nandan108\InvFlux\Domain\Location\LocationBlueprint;
use Nandan108\InvFlux\Domain\Location\LocationCode;
use Nandan108\InvFlux\Domain\Location\LocationLevel;
use Nandan108\InvFlux\Domain\Location\LocationTree;
use Nandan108\InvFlux\Exceptions\LocationException;
use PHPUnit\Framework\TestCase;

/**
 * Describing a structure before it is built: the codes a level holds, the cartesian product of
 * levels, and copies of existing locations.
 */
final class LocationBlueprintTest extends TestCase
{
    public function testANumericRangeKeepsThePaddingOfItsFirstEndAndHonoursTheStep(): void
    {
        self::assertSame(['r01', 'r02', 'r03'], LocationLevel::range(1, 'r', '01', '03')->codes);
        $unpadded = LocationLevel::range(1, 'a', '1', '10')->codes;
        self::assertSame(['a1', 'a2', 'a10'], [$unpadded[0], $unpadded[1], $unpadded[9]], 'no leading zero, no padding');
        self::assertSame(['b1', 'b3', 'b5'], LocationLevel::range(1, 'b', '1', '6', 2)->codes);
        self::assertSame(['LA-x', 'LB-x', 'LC-x'], LocationLevel::range(1, 'L', 'A', 'C', 1, '-x')->codes);
        self::assertSame(['a', 'c'], LocationLevel::range(1, '', 'a', 'c', 2)->codes);
    }

    public function testDigitsGivenPadEveryNumberWhateverTheEndsSay(): void
    {
        self::assertSame(['a005', 'a006'], LocationLevel::range(1, 'a', '5', '6', 1, '', null, 3)->codes);
        self::assertSame(['r8', 'r9', 'r10'], LocationLevel::range(1, 'r', '08', '10', 1, '', null, 1)->codes, 'one digit: no padding, though the end has a zero');
        self::assertSame(['Aisle 005'], LocationLevel::range(1, 'a', '5', '5', 1, '', 'Aisle', 3)->names);
        self::assertSame(['zA', 'zB'], LocationLevel::range(1, 'z', 'A', 'B', 1, '', null, 3)->codes, 'letters are never padded');
    }

    public function testAListIsTrimmedAndAStrayBlankIgnored(): void
    {
        self::assertSame(['cold', 'dry'], LocationLevel::list(2, [' cold', '', 'dry '])->codes);
    }

    public function testALevelNamesItsLocationsAfterWhatSetsEachApart(): void
    {
        self::assertSame(['Aisle 05', 'Aisle 06'], LocationLevel::range(1, 'a', '05', '06', 1, '', ' Aisle ')->names);
        self::assertSame(['Bay A', 'Bay B'], LocationLevel::range(1, 'z', 'A', 'B', 1, '-x', 'Bay')->names);
        self::assertSame(['Zone cold', 'Zone dry'], LocationLevel::list(1, ['cold', 'dry'], 'Zone')->names);
        self::assertSame([null, null], LocationLevel::range(1, 'a', '1', '2', 1, '', '  ')->names, 'a blank name is none');

        $forest = LocationBlueprint::fromLevels([
            LocationLevel::range(1, 'a', '1', '2', 1, '', 'Aisle'),
            LocationLevel::range(2, 'r', '01', '02'),
        ], 100);
        self::assertSame(['Aisle 1', 'Aisle 2'], array_map(static fn (LocationBlueprint $b): ?string => $b->name, $forest));
        self::assertNull($forest[0]->children[0]->name);
    }

    /** @return iterable<string, array{\Closure(): LocationLevel, string, array<string, scalar|null>}> */
    public static function refusals(): iterable
    {
        yield 'a name too long once numbered' => [static fn (): LocationLevel => LocationLevel::range(1, 'a', '1', '2', 1, '', str_repeat('x', 99)), LocationException::NAME_TOO_LONG, []];
        yield 'ends of two kinds' => [static fn (): LocationLevel => LocationLevel::range(2, 'r', '1', 'C'), LocationException::INVALID_LEVEL, ['level' => 2, 'detail' => 'bounds']];
        yield 'letters of two cases' => [static fn (): LocationLevel => LocationLevel::range(1, '', 'a', 'C'), LocationException::INVALID_LEVEL, ['detail' => 'bounds']];
        yield 'backwards' => [static fn (): LocationLevel => LocationLevel::range(1, '', '9', '2'), LocationException::INVALID_LEVEL, ['detail' => 'order']];
        yield 'no digits' => [static fn (): LocationLevel => LocationLevel::range(1, '', '1', '2', 1, '', null, 0), LocationException::INVALID_LEVEL, ['detail' => 'digits']];
        yield 'too many digits' => [static fn (): LocationLevel => LocationLevel::range(1, '', '1', '2', 1, '', null, 9), LocationException::INVALID_LEVEL, ['detail' => 'digits']];
        yield 'a zero step' => [static fn (): LocationLevel => LocationLevel::range(1, '', '1', '2', 0), LocationException::INVALID_LEVEL, ['detail' => 'step']];
        yield 'too wide' => [static fn (): LocationLevel => LocationLevel::range(1, '', '1', '1001'), LocationException::INVALID_LEVEL, ['detail' => 'size']];
        yield 'an empty list' => [static fn (): LocationLevel => LocationLevel::list(3, [' ', '']), LocationException::INVALID_LEVEL, ['level' => 3, 'detail' => 'empty']];
        yield 'a duplicate, without case' => [static fn (): LocationLevel => LocationLevel::list(1, ['Cold', 'cold']), LocationException::DUPLICATE_CODE, ['code' => 'cold']];
        yield 'a slash in a code' => [static fn (): LocationLevel => LocationLevel::range(1, 'a/', '1', '2'), LocationException::INVALID_CODE, []];
    }

    /**
     * @param \Closure(): LocationLevel  $make
     * @param array<string, scalar|null> $context
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function testALevelThatCannotBeReadIsRefusedWithItsReason(\Closure $make, string $reason, array $context): void
    {
        try {
            $make();
            self::fail('Expected a refusal.');
        } catch (LocationException $e) {
            self::assertSame($reason, $e->reason());
            foreach ($context as $key => $value) {
                self::assertSame($value, $e->context()[$key] ?? null, $key);
            }
        }
    }

    public function testLevelsMultiplyAndTheTotalIsCheckedBeforeAnythingIsBuilt(): void
    {
        $forest = LocationBlueprint::fromLevels([
            LocationLevel::range(1, 'a', '1', '2'),
            LocationLevel::range(2, 'r', '1', '3'),
        ], 100);

        self::assertSame(['a1', 'a2'], array_map(static fn (LocationBlueprint $b): string => $b->code, $forest));
        self::assertSame(['r1', 'r2', 'r3'], array_map(static fn (LocationBlueprint $b): string => $b->code, $forest[1]->children));

        try {
            LocationBlueprint::fromLevels([LocationLevel::range(1, '', '1', '50'), LocationLevel::range(2, '', '1', '50')], 2000);
            self::fail('50 + 2500 is over 2000.');
        } catch (LocationException $e) {
            self::assertSame([LocationException::TOO_MANY, 2550], [$e->reason(), $e->context()['count']]);
        }
    }

    public function testACopyCarriesNamesAndLiveSublocationsAndRefusesItsOwnSubtreeAsDestination(): void
    {
        // zb (Zone B) › r1 › l1 ; zb › r2 (archived) ; zc
        $tree = self::tree([
            [1, null, 'zb', 'Zone B', false],
            [2, 1, 'r1', null, false],
            [3, 2, 'l1', null, false],
            [4, 1, 'r2', null, true],
            [5, null, 'zc', null, false],
        ]);

        $copy = LocationBlueprint::copyOf($tree, [1, 2], 5);
        self::assertCount(1, $copy, 'r1 travels with zb, once');
        self::assertSame(['zb', 'Zone B'], [$copy[0]->code, $copy[0]->name]);
        self::assertSame(['r1'], array_map(static fn (LocationBlueprint $b): string => $b->code, $copy[0]->children), 'the retired r2 is left out');
        self::assertSame('l1', $copy[0]->children[0]->children[0]->code);

        foreach ([[[1], 3, LocationException::CYCLE], [[4], 5, LocationException::ARCHIVED], [[9], 5, LocationException::NOT_FOUND]] as [$sources, $to, $reason]) {
            try {
                LocationBlueprint::copyOf($tree, $sources, $to);
                self::fail("Expected {$reason}.");
            } catch (LocationException $e) {
                self::assertSame($reason, $e->reason());
            }
        }
    }

    /** @param list<array{int, ?int, string, ?string, bool}> $rows id, parent, code, name, archived */
    private static function tree(array $rows): LocationTree
    {
        $byId = [];
        foreach ($rows as [$id, $parent, $code]) {
            $byId[$id] = ['parent' => $parent, 'code' => $code];
        }
        $out = [];
        foreach ($rows as [$id, $parent, $code, $name, $archived]) {
            $path = $code;
            for ($at = $parent; null !== $at; $at = $byId[$at]['parent']) {
                $path = $byId[$at]['code'].'/'.$path;
            }
            $l = new Location();
            $l->id = $id;
            $l->parent_id = $parent;
            $l->code = $code;
            $l->name = $name;
            $l->path = $path;
            $l->sort_key = LocationCode::sortKey($path);
            $l->archived_at = $archived ? new \DateTimeImmutable() : null;
            $out[] = $l;
        }

        return new LocationTree($out);
    }
}
