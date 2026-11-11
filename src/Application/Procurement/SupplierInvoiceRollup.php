<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Procurement;

use Nandan108\InvFlux\Domain\Procurement\PurchaseOrderLine;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrderRepository;
use Nandan108\InvFlux\Domain\Procurement\SupplierInvoiceLine;
use Nandan108\InvFlux\Exceptions\InvalidSupplierInvoiceException;

/**
 * The two figures an ordered line caches from its invoices, recomputed from the documents that
 * justify them — whether an invoice was just recorded, corrected or deleted.
 *
 * `qty_invoiced` is the sum over every invoice line against the ordered line. `unit_cost_invoiced`
 * is the rate on the latest document, and within one document the last line stated (a correction
 * inside the same invoice is the one the supplier means).
 *
 * "Latest" is the invoice's own order, by invoice id, never the line's: correcting an older invoice
 * rewrites its lines under new ids, and it must not overtake a newer invoice because of that. When
 * nothing is left against the line, both figures go back to unknown.
 *
 * @internal
 */
final class SupplierInvoiceRollup
{
    /**
     * The order's lines keyed by product: within one order a line is named by its product, since an
     * order carries one line per product, so a billed product finds its ordered line directly.
     *
     * @return array<int, PurchaseOrderLine>
     */
    public static function orderLinesBySubject(PurchaseOrderRepository $purchaseOrders, int $poId): array
    {
        $bySubject = [];
        foreach ($purchaseOrders->linesForPurchaseOrder($poId) as $line) {
            $bySubject[$line->subject_id] = $line;
        }

        return $bySubject;
    }

    /**
     * Group an invoice's lines by the product they bill, stamping each with the invoice's order.
     *
     * @param array<int, PurchaseOrderLine> $orderLines keyed by subject id
     * @param list<SupplierInvoiceLine>     $lines
     *
     * @return array<int, non-empty-list<SupplierInvoiceLine>> keyed by subject id
     *
     * @throws InvalidSupplierInvoiceException when a line bills a product this order does not contain
     */
    public static function billedBySubject(array $orderLines, array $lines, int $poId): array
    {
        $billed = [];
        foreach ($lines as $line) {
            if (!isset($orderLines[$line->subject_id])) {
                // Billing a product this order does not have is a dispute, not a line we can value:
                // no ordered line to attach the rate to, and no receipt that will consume it. Refused
                // here rather than half-recorded; the Pro match is what has somewhere to put it.
                throw InvalidSupplierInvoiceException::lineNotOnOrder($line->subject_id);
            }
            // Every line bills this invoice's order: the database refuses one that names another
            // (the invoice's diamond constraint), and stating it here means a caller cannot.
            $line->po_id = $poId;
            $billed[$line->subject_id][] = $line;
        }

        return $billed;
    }

    /**
     * An invoice's lines as plain figures, for an event payload that must outlive the rows.
     *
     * @param list<SupplierInvoiceLine> $lines
     *
     * @return list<array{subjectId: int, qty: int, unitCost: string}>
     */
    public static function summarize(array $lines): array
    {
        return array_map(
            static fn (SupplierInvoiceLine $l): array => ['subjectId' => $l->subject_id, 'qty' => $l->qty, 'unitCost' => $l->unit_cost],
            $lines,
        );
    }

    /**
     * @param list<SupplierInvoiceLine> $lines            every invoice line now standing against this ordered line,
     *                                                    ordered by line id within each invoice
     * @param int|null                  $pendingInvoiceId the id the lines with `invoice_id = 0` will
     *                                                    take — null for an invoice not saved yet,
     *                                                    which is newer than any saved one
     */
    public static function apply(PurchaseOrderLine $orderLine, array $lines, ?int $pendingInvoiceId = null): PurchaseOrderLine
    {
        if ([] === $lines) {
            $orderLine->qty_invoiced = null;
            $orderLine->unit_cost_invoiced = null;

            return $orderLine;
        }

        $rank = static fn (SupplierInvoiceLine $l): int => 0 !== $l->invoice_id
            ? $l->invoice_id
            : ($pendingInvoiceId ?? PHP_INT_MAX);
        // Stable: lines of one invoice keep the order they were given in.
        usort($lines, static fn (SupplierInvoiceLine $a, SupplierInvoiceLine $b): int => $rank($a) <=> $rank($b));

        $qty = 0;
        foreach ($lines as $line) {
            $qty += $line->qty;
        }
        $orderLine->qty_invoiced = $qty;
        $orderLine->unit_cost_invoiced = $lines[array_key_last($lines)]->unit_cost;

        return $orderLine;
    }
}
