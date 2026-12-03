<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Demand;

use Nandan108\InvFlux\Registry\MovementTypeDefinition;

/**
 * The movement types that count as demand, and which way, as declared on their definitions.
 *
 * Built from every source of movement types an install has (the base set, and whatever add-ons
 * contribute), so a type an add-on declares demand-bearing is counted by every reader of demand
 * statistics without any change here. Only non-zero signs are kept: an undeclared type is not
 * demand.
 *
 * @api
 */
final class DemandSigns
{
    /**
     * @param array<string, array<string, int>> $signs owner key => code => -1|1
     */
    private function __construct(private readonly array $signs)
    {
    }

    /**
     * @param iterable<string, iterable<MovementTypeDefinition>> ...$sources owner key => definitions,
     *                                                                       one map per source; a later
     *                                                                       non-zero sign for the same
     *                                                                       type wins
     */
    public static function from(iterable ...$sources): self
    {
        $signs = [];
        foreach ($sources as $byOwner) {
            foreach ($byOwner as $ownerKey => $definitions) {
                foreach ($definitions as $definition) {
                    if (0 !== $definition->demandSign) {
                        $signs[$ownerKey][$definition->code] = $definition->demandSign;
                    }
                }
            }
        }

        return new self($signs);
    }

    /** @return array<string, array<string, int>> owner key => code => -1|1 */
    public function all(): array
    {
        return $this->signs;
    }

    public function isEmpty(): bool
    {
        return [] === $this->signs;
    }
}
