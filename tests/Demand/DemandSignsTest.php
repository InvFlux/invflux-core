<?php

declare(strict_types=1);

namespace Tests\Demand;

use Nandan108\InvFlux\Demand\DemandSigns;
use Nandan108\InvFlux\Demand\DemandStats;
use Nandan108\InvFlux\Exceptions\ConfigurationException;
use Nandan108\InvFlux\Registry\BaseMovementType;
use Nandan108\InvFlux\Registry\MovementTypeDefinition;
use Nandan108\InvFlux\Schema\Extension\SlotSpaceAssembler;
use Nandan108\InvFlux\Schema\Extension\SlotSpaceContribution;
use Nandan108\InvFlux\Schema\Extension\SlotSpaceContributor;
use Nandan108\InvFlux\Schema\SlotSpaceFactory;
use Nandan108\InvFlux\Schema\Stt;
use PHPUnit\Framework\TestCase;

final class DemandSignsTest extends TestCase
{
    /**
     * The base set's declarations, stated once in full: a change to any of them changes what every
     * "sales per day" figure means, so it should be a deliberate edit to this table.
     */
    public function testTheBaseSetDeclaresBookingsAndReversalsOnly(): void
    {
        self::assertSame([BaseMovementType::OWNER_KEY => [
            BaseMovementType::BOOK_RESERVED             => 1,
            BaseMovementType::BOOK_RECOVERED            => 1,
            BaseMovementType::CORRECTION_RESTOCK        => -1,
            BaseMovementType::CORRECTION_WRITEOFF_CTD   => -1,
            BaseMovementType::CORRECTION_RESTOCK_CREATE => -1,
            BaseMovementType::HOST_EDIT_RELEASE         => -1,
            BaseMovementType::HOST_EDIT_BOOK            => 1,
            BaseMovementType::HOST_DELETE_RELEASE       => -1,
            BaseMovementType::REFUND_RESTOCK            => -1,
            BaseMovementType::CANCEL_RESTOCK            => -1,
        ]], DemandSigns::from([BaseMovementType::OWNER_KEY => BaseMovementType::definitions()])->all());
    }

    /** Movements that touch `ctd` without being a sale or its reversal stay out. */
    public function testRebuildsCatchUpsAndReleasesForNoOrderAreNotDemand(): void
    {
        $signs = DemandSigns::from([BaseMovementType::OWNER_KEY => BaseMovementType::definitions()])->all()[BaseMovementType::OWNER_KEY];

        foreach ([
            BaseMovementType::RESERVE, BaseMovementType::RELEASE, BaseMovementType::CLEAR_CTD,
            BaseMovementType::DISPATCH_REVERSAL, BaseMovementType::STRANDED_RELEASE,
            BaseMovementType::RECONCILE, BaseMovementType::ONHAND_CORRECTION, BaseMovementType::STOCK_ADJUST_ATP,
        ] as $code) {
            self::assertArrayNotHasKey($code, $signs, $code);
        }
    }

    public function testASignOtherThanMinusOneZeroOrOneIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        new MovementTypeDefinition('sold', 'Sold', demandSign: 2);
    }

    /** An add-on's booking is counted beside the base set's, with no change to the reader. */
    public function testSourcesFoldTogetherAndALaterSignWins(): void
    {
        $signs = DemandSigns::from(
            ['invflux' => [new MovementTypeDefinition('book', 'Book', demandSign: 1)]],
            ['market'  => [new MovementTypeDefinition('mkt_sold', 'Marketplace sale', demandSign: 1)]],
            ['invflux' => [new MovementTypeDefinition('book', 'Book', demandSign: -1)]],
        );

        self::assertSame(['invflux' => ['book' => -1], 'market' => ['mkt_sold' => 1]], $signs->all());
        self::assertTrue(DemandSigns::from()->isEmpty());
    }

    /** A labeled redeclaration wins the label, but never drops the sign the other one declared. */
    public function testRedeclaringATypeKeepsItsDemandSign(): void
    {
        $assembled = (new SlotSpaceAssembler(new SlotSpaceFactory(), [
            $this->contributor(static fn (SlotSpaceContribution $c) => $c
                ->registerMovementTypes('market', new MovementTypeDefinition('mkt_sold', 'mkt_sold', demandSign: 1))
                ->registerMovementTypes('market', new MovementTypeDefinition('mkt_sold', 'Marketplace sale'))),
        ], ['stt' => Stt::NATIVE]))->assemble();

        $type = $assembled->movementTypes['market'][0];
        self::assertSame('Marketplace sale', $type->name);
        self::assertSame(1, $type->demandSign);
    }

    public function testDerivedFiguresOfTheStats(): void
    {
        $now = new \DateTimeImmutable();
        $stats = new DemandStats(7, 30, 20.0, 15.0, 30, 2.0, $now, $now);
        self::assertEqualsWithDelta(5.0, $stats->daysOutOfStock(), 1e-9);
        self::assertEqualsWithDelta(0.75, $stats->inStockFraction() ?? 0.0, 1e-9);

        $unseen = new DemandStats(7, 30, 0.0, 0.0, 0, null, null, $now);
        self::assertNull($unseen->inStockFraction());
        self::assertSame(0.0, $unseen->daysOutOfStock());
    }

    /** @param \Closure(SlotSpaceContribution): mixed $contribute */
    private function contributor(\Closure $contribute): SlotSpaceContributor
    {
        return new class($contribute) implements SlotSpaceContributor {
            /** @param \Closure(SlotSpaceContribution): mixed $contribute */
            public function __construct(private readonly \Closure $contribute)
            {
            }

            #[\Override]
            public function key(): string
            {
                return 'market';
            }

            #[\Override]
            public function priority(): int
            {
                return 100;
            }

            #[\Override]
            public function contribute(SlotSpaceContribution $contribution): void
            {
                ($this->contribute)($contribution);
            }
        };
    }
}
