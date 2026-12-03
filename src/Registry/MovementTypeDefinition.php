<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Registry;

use Nandan108\InvFlux\Exceptions\ConfigurationException;

/**
 * Declare one allowed movement type owned by a subsystem.
 *
 * **Demand sign.** Whether a movement of this type is customer demand, and which way: `+1` a
 * booking (the moment an order's demand became real), `-1` a reversal (the demand un-happened: a
 * cancellation, a return, an order edited down or deleted), `0` anything else. Declared on the type,
 * never read off the slot transition, because the same transition means different things: a
 * reconciliation rebuild or a catch-up into `ctd` is not a sale, and releasing units held for no
 * order is not a cancellation. Undeclared is `0`, so a type an add-on registers is invisible to
 * demand statistics until it says otherwise, and one that registers a new sales channel's booking
 * declares `+1` and is counted everywhere those statistics are read.
 *
 * @api
 */
final class MovementTypeDefinition
{
    /** Build one movement type definition. */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly ?string $description = null,
        public readonly bool $active = true,
        public readonly int $demandSign = 0,
    ) {
        if ('' === $this->code) {
            throw new ConfigurationException('Movement type code must be a non-empty string.', 'empty_movement_type_code');
        }

        if (strlen($this->code) > 32) {
            throw new ConfigurationException('Movement type code must be at most 32 characters long.', 'movement_type_code_too_long');
        }

        if (!\in_array($this->demandSign, [-1, 0, 1], true)) {
            throw new ConfigurationException('Movement type demand sign must be -1, 0 or 1.', 'invalid_movement_type_demand_sign');
        }

        if ('' === $this->name) {
            throw new ConfigurationException('Movement type name must be a non-empty string.', 'empty_movement_type_name');
        }
    }
}
