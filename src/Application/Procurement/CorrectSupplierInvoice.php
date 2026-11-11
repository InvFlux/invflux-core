<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Procurement;

use Nandan108\InvFlux\Domain\Procurement\PoEvent;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrder;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrderRepository;
use Nandan108\InvFlux\Domain\Procurement\SupplierInvoice;
use Nandan108\InvFlux\Domain\Procurement\SupplierInvoiceLine;
use Nandan108\InvFlux\Exceptions\DuplicateSupplierInvoiceException;
use Nandan108\InvFlux\Exceptions\InvalidSupplierInvoiceException;

/**
 * Correct what a recorded supplier invoice says: its number, date, currency, stated total, note and
 * lines, replaced as a whole.
 *
 * **An ordinary edit with an audit entry, not a reversal.** An invoice records; it does not post. It
 * moved no stock and no receipt was valued from it retroactively, so nothing downstream has to be
 * unwound: the document is replaced in place, the ordered lines' cached figures are recomputed from
 * the invoices that now stand, and the order's timeline keeps what the invoice said before.
 *
 * Receipts already posted keep the cost they froze. A price typo that reached a receipt is fixed by
 * correcting that receipt, which is a separate act with its own consequences.
 */
final class CorrectSupplierInvoice
{
    public const EVENT_CORRECTED = 'po.invoice_corrected';

    public function __construct(private readonly PurchaseOrderRepository $purchaseOrders)
    {
    }

    /**
     * @param list<SupplierInvoiceLine> $lines the invoice's lines as they now stand
     *
     * @throws InvalidSupplierInvoiceException   when the invoice is not this order's, bills nothing, or
     *                                           bills a product the order does not contain
     * @throws DuplicateSupplierInvoiceException when another invoice on the order has the new number
     */
    public function __invoke(
        PurchaseOrder $po,
        SupplierInvoice $invoice,
        string $reference,
        ?\DateTimeImmutable $invoicedAt,
        string $currency,
        ?string $statedTotal,
        ?string $note,
        array $lines,
        ?int $actorId = null,
    ): SupplierInvoice {
        $poId = (int) $po->id;
        $invoiceId = (int) $invoice->id;
        if ($invoice->po_id !== $poId) {
            throw InvalidSupplierInvoiceException::notOnOrder($invoiceId);
        }
        if ([] === $lines) {
            // Nothing billed is not an invoice: removing one is a deletion, said as such.
            throw InvalidSupplierInvoiceException::empty();
        }

        $orderLines = SupplierInvoiceRollup::orderLinesBySubject($this->purchaseOrders, $poId);
        $billed = SupplierInvoiceRollup::billedBySubject($orderLines, $lines, $poId);
        foreach ($lines as $line) {
            $line->invoice_id = $invoiceId;
        }

        // Every invoice line on the order, split into this invoice's previous lines and the rest.
        $previous = [];
        $others = [];
        foreach ($this->purchaseOrders->supplierInvoiceLinesForOrderLines($poId, array_keys($orderLines)) as $subjectId => $standing) {
            foreach ($standing as $line) {
                if ($line->invoice_id === $invoiceId) {
                    $previous[] = $line;
                } else {
                    $others[$subjectId][] = $line;
                }
            }
        }

        // Every product the invoice billed before or bills now: one it stopped billing loses its share.
        $affected = array_unique([...array_keys($billed), ...array_map(static fn (SupplierInvoiceLine $l): int => $l->subject_id, $previous)]);
        $touched = [];
        foreach ($affected as $subjectId) {
            $touched[] = SupplierInvoiceRollup::apply($orderLines[$subjectId], [...$others[$subjectId] ?? [], ...$billed[$subjectId] ?? []]);
        }

        $previousReference = $invoice->reference;
        $invoice->reference = trim($reference);
        $invoice->invoiced_at = $invoicedAt;
        $invoice->currency = $currency;
        $invoice->stated_total = $statedTotal;
        $invoice->note = $note;

        $saved = $this->purchaseOrders->replaceSupplierInvoice($invoice, $lines, $touched);

        $this->purchaseOrders->recordPoEvent(PoEvent::newWith([
            'po_id'      => $poId,
            'event_type' => self::EVENT_CORRECTED,
            'actor_id'   => $actorId,
            'note'       => $saved->reference,
            'payload'    => json_encode([
                'invoiceId' => $invoiceId,
                'lineCount' => \count($lines),
                'currency'  => $saved->currency,
                // What the invoice said before, so the timeline keeps it once the rows are replaced.
                'previous'  => [
                    'reference' => $previousReference,
                    'lines'     => SupplierInvoiceRollup::summarize($previous),
                ],
            ], JSON_THROW_ON_ERROR),
        ]));

        return $saved;
    }
}
