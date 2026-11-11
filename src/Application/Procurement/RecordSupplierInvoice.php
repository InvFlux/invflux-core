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
 * Record what a supplier charged, and carry the two consequences onto the ordered lines.
 *
 * **The two cached fields are maintained differently, and the difference is the design.**
 * `qty_invoiced` accumulates — "how many units have we been billed for" is a running total, so it is
 * re-summed from every invoice line against that ordered line. `unit_cost_invoiced` is replaced —
 * "what does a unit cost now" is a current rate, and the latest document is the answer.
 *
 * Replacing rather than averaging is what keeps a multi-delivery order correct without anyone doing
 * arithmetic. Each goods receipt freezes the rate standing when it is posted, and the subject's
 * weighted-average cost blends across those frozen snapshots. So a part delivery billed at one price
 * and the remainder at another value correctly on their own; a blended figure on the order line
 * would value *both* deliveries at an average neither was bought at.
 *
 * **It records; it does not post.** No stock moves, no purchase-order status changes, no payable
 * opens. The order's own lifecycle cannot be reached from here at all — deliberately, because
 * financial facts are a projection of operational ones and never drive them.
 */
final class RecordSupplierInvoice
{
    public const EVENT_RECORDED = 'po.invoice_recorded';

    public function __construct(private readonly PurchaseOrderRepository $purchaseOrders)
    {
    }

    /**
     * The invoice arrives already valid — {@see SupplierInvoice} refuses to exist without a
     * reference and a currency, so defaulting the currency to the order's is the caller's job and
     * happens before construction. Nothing is invented here.
     *
     * @param list<SupplierInvoiceLine> $lines each carrying `po_line_id`, `qty` and `unit_cost`
     *
     * @throws InvalidSupplierInvoiceException   when a line bills something this order does not contain
     * @throws DuplicateSupplierInvoiceException when the order already has an invoice under this number
     */
    public function __invoke(
        PurchaseOrder $po,
        SupplierInvoice $invoice,
        array $lines,
        ?int $actorId = null,
    ): SupplierInvoice {
        if ([] === $lines) {
            throw InvalidSupplierInvoiceException::empty();
        }

        $invoice->po_id = (int) $po->id;
        $invoice->recorded_at = new \DateTimeImmutable();
        $invoice->recorded_by = $actorId;

        $orderLines = SupplierInvoiceRollup::orderLinesBySubject($this->purchaseOrders, (int) $po->id);
        $billed = SupplierInvoiceRollup::billedBySubject($orderLines, $lines, (int) $po->id);

        $priorLines = $this->purchaseOrders->supplierInvoiceLinesForOrderLines((int) $po->id, array_keys($billed));

        $touched = [];
        foreach ($billed as $subjectId => $newLines) {
            $touched[] = SupplierInvoiceRollup::apply($orderLines[$subjectId], [...$priorLines[$subjectId] ?? [], ...$newLines]);
        }

        $saved = $this->purchaseOrders->recordSupplierInvoice($invoice, $lines, $touched);

        $this->purchaseOrders->recordPoEvent(PoEvent::newWith([
            'po_id'      => (int) $po->id,
            'event_type' => self::EVENT_RECORDED,
            'actor_id'   => $actorId,
            'note'       => $invoice->reference,
            'payload'    => json_encode([
                'invoiceId' => $saved->id,
                'lineCount' => \count($lines),
                'currency'  => $invoice->currency,
            ], JSON_THROW_ON_ERROR),
        ]));

        return $saved;
    }
}
