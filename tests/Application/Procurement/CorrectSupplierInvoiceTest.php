<?php

declare(strict_types=1);

namespace Tests\Application\Procurement;

use Nandan108\InvFlux\Application\Procurement\CorrectSupplierInvoice;
use Nandan108\InvFlux\Application\Procurement\DeleteSupplierInvoice;
use Nandan108\InvFlux\Domain\Procurement\PoEvent;
use Nandan108\InvFlux\Domain\Procurement\PoStatus;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrder;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrderLine;
use Nandan108\InvFlux\Domain\Procurement\PurchaseOrderRepository;
use Nandan108\InvFlux\Domain\Procurement\SupplierInvoice;
use Nandan108\InvFlux\Domain\Procurement\SupplierInvoiceLine;
use Nandan108\InvFlux\Exceptions\InvalidSupplierInvoiceException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Correcting and deleting a recorded invoice: the ordered lines' cached figures are recomputed from
 * the invoices that stand afterwards, and the order's timeline keeps what the invoice said before.
 */
final class CorrectSupplierInvoiceTest extends TestCase
{
    /** @var array<int, PurchaseOrderLine> the ordered lines handed back for saving, keyed by subject */
    private array $touched = [];

    /** @var list<SupplierInvoiceLine> */
    private array $savedLines = [];

    private ?PoEvent $event = null;

    private bool $deleted = false;

    private function po(): PurchaseOrder
    {
        return PurchaseOrder::newWith(['id' => 1, 'supplier_id' => 1, 'status' => PoStatus::InTransit, 'currency' => 'EUR']);
    }

    private function orderLine(int $subjectId): PurchaseOrderLine
    {
        return PurchaseOrderLine::newWith(['po_id' => 1, 'subject_id' => $subjectId, 'qty_requested' => 100, 'unit_cost' => '10.0000']);
    }

    private function invoice(int $id, string $reference, int $poId = 1): SupplierInvoice
    {
        return SupplierInvoice::newWith(['id' => $id, 'po_id' => $poId, 'reference' => $reference, 'currency' => 'EUR']);
    }

    private function line(int $invoiceId, int $id, int $subjectId, int $qty, string $unitCost): SupplierInvoiceLine
    {
        return SupplierInvoiceLine::newWith([
            'id' => $id, 'invoice_id' => $invoiceId, 'po_id' => 1, 'subject_id' => $subjectId, 'qty' => $qty, 'unit_cost' => $unitCost,
        ]);
    }

    private function newLine(int $subjectId, int $qty, string $unitCost): SupplierInvoiceLine
    {
        return SupplierInvoiceLine::newWith(['subject_id' => $subjectId, 'qty' => $qty, 'unit_cost' => $unitCost]);
    }

    /**
     * @param list<PurchaseOrderLine>               $orderLines
     * @param array<int, list<SupplierInvoiceLine>> $standing   every invoice line on the order, keyed by subject
     */
    private function repo(array $orderLines, array $standing): PurchaseOrderRepository & MockObject
    {
        $repo = $this->createMock(PurchaseOrderRepository::class);
        $repo->method('linesForPurchaseOrder')->willReturn($orderLines);
        $repo->method('supplierInvoiceLinesForOrderLines')->willReturn($standing);
        $repo->method('recordPoEvent')->willReturnCallback(function (PoEvent $e): PoEvent {
            $this->event = $e;

            return $e;
        });
        $capture = function (array $t): void {
            foreach ($t as $line) {
                /** @var PurchaseOrderLine $line */
                $this->touched[$line->subject_id] = $line;
            }
        };
        $repo->method('replaceSupplierInvoice')->willReturnCallback(
            function (SupplierInvoice $inv, array $lines, array $t) use ($capture): SupplierInvoice {
                /** @var list<SupplierInvoiceLine> $lines */
                $this->savedLines = $lines;
                $capture($t);

                return $inv;
            },
        );
        $repo->method('deleteSupplierInvoice')->willReturnCallback(
            function (SupplierInvoice $inv, array $t) use ($capture): void {
                $this->deleted = true;
                $capture($t);
            },
        );

        return $repo;
    }

    /** @return array<string, mixed> */
    private function payload(PoEvent $event): array
    {
        /** @psalm-var array<string, mixed> $decoded */
        $decoded = json_decode((string) $event->payload, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /** The owner's case: a typo of 2 corrected to 1 leaves 1 billed, not 3. */
    public function testACorrectionReplacesTheInvoiceRatherThanAddingToIt(): void
    {
        $repo = $this->repo([$this->orderLine(10)], [10 => [$this->line(5, 50, 10, 2, '4.0000')]]);

        $saved = (new CorrectSupplierInvoice($repo))(
            $this->po(),
            $this->invoice(5, 'INV-2610-342'),
            'INV-2610-342',
            null,
            'EUR',
            null,
            null,
            [$this->newLine(10, 1, '4.0000')],
            actorId: 7,
        );

        self::assertSame(5, $saved->id, 'the same document, not a new one');
        self::assertSame(1, $this->touched[10]->qty_invoiced);
        self::assertSame(5, $this->savedLines[0]->invoice_id, 'the lines stay this invoice\'s');
    }

    /**
     * Correcting an older invoice must not make it the latest rate: its rewritten lines take new ids,
     * but "latest" is the invoice's order.
     */
    public function testCorrectingAnOlderInvoiceKeepsTheNewerRate(): void
    {
        $repo = $this->repo([$this->orderLine(10)], [10 => [
            $this->line(5, 50, 10, 3, '4.0000'),
            $this->line(6, 60, 10, 2, '4.5000'),
        ]]);

        (new CorrectSupplierInvoice($repo))(
            $this->po(),
            $this->invoice(5, 'INV-A'),
            'INV-A',
            null,
            'EUR',
            null,
            null,
            [$this->newLine(10, 3, '3.9000')],
        );

        self::assertSame('4.5000', $this->touched[10]->unit_cost_invoiced, 'invoice 6 is still the latest');
        self::assertSame(5, $this->touched[10]->qty_invoiced);
    }

    /** A product the invoice no longer bills loses its share, back to unknown when nothing is left. */
    public function testAProductDroppedFromTheInvoiceIsRecomputedToo(): void
    {
        $repo = $this->repo([$this->orderLine(10), $this->orderLine(11)], [
            10 => [$this->line(5, 50, 10, 2, '4.0000')],
            11 => [$this->line(5, 51, 11, 1, '7.0000')],
        ]);

        (new CorrectSupplierInvoice($repo))(
            $this->po(),
            $this->invoice(5, 'INV-A'),
            'INV-A',
            null,
            'EUR',
            null,
            null,
            [$this->newLine(10, 2, '4.0000')],
        );

        self::assertNull($this->touched[11]->qty_invoiced);
        self::assertNull($this->touched[11]->unit_cost_invoiced);
    }

    /** The timeline keeps the previous number and figures, and the new number is the event's note. */
    public function testTheEventKeepsWhatTheInvoiceSaidBefore(): void
    {
        $repo = $this->repo([$this->orderLine(10)], [10 => [$this->line(5, 50, 10, 2, '4.0000')]]);

        (new CorrectSupplierInvoice($repo))(
            $this->po(),
            $this->invoice(5, 'INV-34'),
            ' INV-342 ',
            null,
            'EUR',
            null,
            null,
            [$this->newLine(10, 1, '4.0000')],
        );

        $event = $this->event;
        self::assertInstanceOf(PoEvent::class, $event);
        self::assertSame(CorrectSupplierInvoice::EVENT_CORRECTED, $event->event_type);
        self::assertSame('INV-342', $event->note, 'renamed, and trimmed');
        self::assertSame(
            ['reference' => 'INV-34', 'lines' => [['subjectId' => 10, 'qty' => 2, 'unitCost' => '4.0000']]],
            $this->payload($event)['previous'] ?? null,
        );
    }

    public function testAnInvoiceFromAnotherOrderIsRefused(): void
    {
        $repo = $this->repo([$this->orderLine(10)], []);
        $repo->expects(self::never())->method('replaceSupplierInvoice');

        $this->expectException(InvalidSupplierInvoiceException::class);
        (new CorrectSupplierInvoice($repo))(
            $this->po(),
            $this->invoice(5, 'INV-A', poId: 2),
            'INV-A',
            null,
            'EUR',
            null,
            null,
            [$this->newLine(10, 1, '4.0000')],
        );
    }

    /** Correcting to nothing is a deletion, and is said as one. */
    public function testACorrectionWithNoLinesIsRefused(): void
    {
        $repo = $this->repo([$this->orderLine(10)], []);

        $this->expectException(InvalidSupplierInvoiceException::class);
        (new CorrectSupplierInvoice($repo))($this->po(), $this->invoice(5, 'INV-A'), 'INV-A', null, 'EUR', null, null, []);
    }

    /** Deleting the duplicate of the owner's case: what the other invoice billed is what stands. */
    public function testDeletingAnInvoiceRecomputesFromTheRest(): void
    {
        $repo = $this->repo([$this->orderLine(10)], [10 => [
            $this->line(5, 50, 10, 1, '4.0000'),
            $this->line(6, 60, 10, 2, '4.2000'),
        ]]);

        (new DeleteSupplierInvoice($repo))($this->po(), $this->invoice(6, 'INV-2610-342'), actorId: 7);

        self::assertTrue($this->deleted);
        self::assertSame(1, $this->touched[10]->qty_invoiced);
        self::assertSame('4.0000', $this->touched[10]->unit_cost_invoiced);
        $event = $this->event;
        self::assertInstanceOf(PoEvent::class, $event);
        self::assertSame(DeleteSupplierInvoice::EVENT_DELETED, $event->event_type);
        self::assertSame([['subjectId' => 10, 'qty' => 2, 'unitCost' => '4.2000']], $this->payload($event)['lines'] ?? null);
    }

    /** Deleting the only invoice puts the line back to "never invoiced". */
    public function testDeletingTheOnlyInvoiceClearsTheFigures(): void
    {
        $repo = $this->repo([$this->orderLine(10)], [10 => [$this->line(5, 50, 10, 2, '4.0000')]]);

        (new DeleteSupplierInvoice($repo))($this->po(), $this->invoice(5, 'INV-A'));

        self::assertNull($this->touched[10]->qty_invoiced);
        self::assertNull($this->touched[10]->unit_cost_invoiced);
    }

    public function testDeletingAnInvoiceFromAnotherOrderIsRefused(): void
    {
        $repo = $this->repo([$this->orderLine(10)], []);
        $repo->expects(self::never())->method('deleteSupplierInvoice');

        $this->expectException(InvalidSupplierInvoiceException::class);
        (new DeleteSupplierInvoice($repo))($this->po(), $this->invoice(5, 'INV-A', poId: 2));
    }
}
