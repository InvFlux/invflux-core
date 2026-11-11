<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Application\Procurement;

use Nandan108\InvFlux\Domain\Procurement\PoEvent;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrder;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrderRepository;
use Nandan108\InvFlux\Domain\Procurement\SupplierInvoice;
use Nandan108\InvFlux\Exceptions\InvalidSupplierInvoiceException;

/**
 * Remove a recorded supplier invoice — one entered on the wrong order, or entered twice.
 *
 * The same standing as a correction: an invoice moved no stock and revalued nothing already posted,
 * so removing it unwinds nothing but the ordered lines' cached figures, which are recomputed from the
 * invoices that remain. The order's timeline keeps what the invoice said.
 */
final class DeleteSupplierInvoice
{
    public const EVENT_DELETED = 'po.invoice_deleted';

    public function __construct(private readonly PurchaseOrderRepository $purchaseOrders)
    {
    }

    /**
     * @throws InvalidSupplierInvoiceException when the invoice is not this order's
     */
    public function __invoke(PurchaseOrder $po, SupplierInvoice $invoice, ?int $actorId = null): void
    {
        $poId = (int) $po->id;
        $invoiceId = (int) $invoice->id;
        if ($invoice->po_id !== $poId) {
            throw InvalidSupplierInvoiceException::notOnOrder($invoiceId);
        }

        $orderLines = SupplierInvoiceRollup::orderLinesBySubject($this->purchaseOrders, $poId);
        $removed = [];
        $removedLines = [];
        $remaining = [];
        foreach ($this->purchaseOrders->supplierInvoiceLinesForOrderLines($poId, array_keys($orderLines)) as $subjectId => $standing) {
            foreach ($standing as $line) {
                if ($line->invoice_id === $invoiceId) {
                    $removed[$subjectId] = true;
                    $removedLines[] = $line;
                } else {
                    $remaining[$subjectId][] = $line;
                }
            }
        }

        $touched = [];
        foreach (array_keys($removed) as $subjectId) {
            $touched[] = SupplierInvoiceRollup::apply($orderLines[$subjectId], $remaining[$subjectId] ?? []);
        }

        $this->purchaseOrders->deleteSupplierInvoice($invoice, $touched);

        $this->purchaseOrders->recordPoEvent(PoEvent::newWith([
            'po_id'      => $poId,
            'event_type' => self::EVENT_DELETED,
            'actor_id'   => $actorId,
            'note'       => $invoice->reference,
            'payload'    => json_encode([
                'invoiceId' => $invoiceId,
                'currency'  => $invoice->currency,
                'lines'     => SupplierInvoiceRollup::summarize($removedLines),
            ], JSON_THROW_ON_ERROR),
        ]));
    }
}
