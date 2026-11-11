<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Exceptions;

/**
 * A supplier invoice number already recorded on this purchase order.
 *
 * Within one order the supplier is fixed, so the same number is the same document: a second entry
 * under it is a re-entry, and summing both would bill the units twice. The way to change what an
 * invoice says is to correct that invoice. Numbers match case-insensitively and ignoring
 * surrounding spaces, since "inv-2610-342 " and "INV-2610-342" name one piece of paper.
 *
 * Carries the existing invoice's id so a caller can point the operator at it rather than only refuse.
 *
 * @api
 */
final class DuplicateSupplierInvoiceException extends InvFluxException
{
    public function __construct(
        public readonly string $reference,
        public readonly int $existingInvoiceId,
    ) {
        parent::__construct(sprintf('Invoice %s is already recorded on this purchase order.', $reference));
    }

    /** The form two invoice numbers are compared in. */
    public static function normalize(string $reference): string
    {
        return mb_strtolower(trim($reference));
    }
}
