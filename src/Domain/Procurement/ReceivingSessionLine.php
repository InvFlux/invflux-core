<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Procurement;

use Nandan108\Attrecord\Attribute\Check;
use Nandan108\Attrecord\Attribute\Column;
use Nandan108\Attrecord\Attribute\Index;
use Nandan108\Attrecord\Attribute\PrimaryKey;
use Nandan108\Attrecord\Attribute\Relation;
use Nandan108\Attrecord\Attribute\Table;
use Nandan108\Attrecord\Attribute\Version;
use Nandan108\Attrecord\Enum\ColumnType;
use Nandan108\Attrecord\Enum\ForeignKeyAction;
use Nandan108\Attrecord\Enum\RelationType;
use Nandan108\Attrecord\Exception\RecordValidationException;
use Nandan108\Attrecord\Record;
use Nandan108\InvFlux\Domain\Subject\Subject;

/**
 * One product's count on a {@see ReceivingSession} — what a worker has entered for it so far.
 *
 * **A row per line, written one line at a time.** Several workers can count one delivery, each taking
 * their own products, and each change reaches the server as that line alone. Writing a line touches
 * only its own row, so two workers on different products never overwrite each other, and nothing has
 * to lock the session to keep their counts apart.
 *
 * **A cleared line keeps its row**, with {@see $qty_received} null. Every screen on the count refreshes
 * by asking which lines changed since it last looked ({@see $updated_at}); a deleted row would never
 * be in that answer, and the other screens would keep showing the figure that was taken away. A
 * cleared line counts nothing: it is left out of the receipt the session becomes, and its row goes
 * with the session.
 *
 * **A write names the version it replaces** ({@see $version}), so a figure on the line is replaced
 * only by a worker whose screen was showing it.
 *
 * Keyed by session and product: a count holds one figure per product.
 *
 * @api
 *
 * @psalm-suppress PossiblyUnusedProperty Properties are hydrated by attrecord from row data.
 */
#[Table(name: 'invflux_receiving_session_lines')]
#[PrimaryKey(columns: ['session_id', 'subject_id'])]
#[Index('idx_session_updated', columns: ['session_id', 'updated_at'])]
#[Check('damaged_within_received', 'qty_received IS NULL OR qty_damaged <= qty_received')]
final class ReceivingSessionLine extends Record
{
    /** The count this line belongs to, and the key's leading member. */
    #[Column(ColumnType::IntUnsigned)]
    public int $session_id = 0;

    /** The product counted, and the key's second member. */
    #[Column(ColumnType::IntUnsigned)]
    #[Index('idx_subject')]
    public int $subject_id = 0;

    /**
     * How many units arrived, as counted so far — 0 included, which says "checked, none arrived".
     * Null when the line was cleared: it counts nothing and is kept only so the clear reaches every
     * screen on the count.
     */
    #[Column(ColumnType::IntUnsigned, nullable: true)]
    public ?int $qty_received = null;

    /** Of {@see $qty_received}, how many arrived damaged. Never more than were received. */
    #[Column(ColumnType::IntUnsigned, default: 0)]
    public int $qty_damaged = 0;

    /**
     * A cost for the line in the store's currency, overriding the one it would inherit — offered
     * only on a count that answers no document, whose reason asks for one. Null inherits.
     */
    #[Column(ColumnType::Decimal, precision: 20, scale: 4, nullable: true)]
    public ?string $unit_cost = null;

    /**
     * The supplier's price for the line in the supplier's currency, when that differs from the
     * store's — the same kind of override as {@see $unit_cost}, on the same counts. Null inherits.
     */
    #[Column(ColumnType::Decimal, precision: 20, scale: 4, nullable: true)]
    public ?string $supplier_price = null;

    /**
     * When the line was last written, stamped by the server — what a refresh asks after. Microsecond
     * precision, because two workers' changes within one second must still order.
     */
    #[Column(ColumnType::DateTime, precision: 6)]
    public ?\DateTimeImmutable $updated_at = null;

    /**
     * Bumped on every write, and what a write names as the figure it replaces.
     *
     * A worker's screen can be up to one refresh behind, so the box they type into may still show a
     * figure someone else has since changed. A write carries the version the screen last saw and is
     * refused when the line has moved on, so a count is only ever replaced by someone who was looking
     * at it. The refusal hands back the current figure; entering it again replaces it knowingly.
     */
    #[Version]
    #[Column(ColumnType::IntUnsigned, default: 1)]
    public int $version = 1;

    /** The user who last wrote the line: who the figure in the box belongs to. */
    #[Column(ColumnType::IntUnsigned, nullable: true)]
    public ?int $updated_by = null;

    #[Relation(
        RelationType::ManyToOne,
        class: ReceivingSession::class,
        foreignKey: 'session_id',
        onDelete: ForeignKeyAction::Cascade,
    )]
    public ?ReceivingSession $session = null;

    #[Relation(
        RelationType::ManyToOne,
        class: Subject::class,
        foreignKey: 'subject_id',
        onDelete: ForeignKeyAction::Restrict,
    )]
    public ?Subject $subject = null;

    /** Whether the line holds a count, as opposed to a cleared one. */
    public function isCounted(): bool
    {
        return null !== $this->qty_received;
    }

    #[\Override]
    public function beforeSave(): void
    {
        $this->updated_at = new \DateTimeImmutable();
    }

    #[\Override]
    public function validate(): void
    {
        if ($this->session_id <= 0 || $this->subject_id <= 0) {
            throw new RecordValidationException(
                'ReceivingSessionLine needs a session and a product.',
                ['field' => 'subject_id', 'session_id' => $this->session_id, 'subject_id' => $this->subject_id],
            );
        }

        if (null !== $this->qty_received && $this->qty_damaged > $this->qty_received) {
            throw new RecordValidationException(
                'ReceivingSessionLine.qty_damaged is part of what was received and cannot exceed it.',
                ['field' => 'qty_damaged', 'qty_received' => $this->qty_received, 'qty_damaged' => $this->qty_damaged],
            );
        }

        if (null === $this->qty_received && 0 !== $this->qty_damaged) {
            throw new RecordValidationException(
                'A cleared ReceivingSessionLine counts nothing, damaged units included.',
                ['field' => 'qty_damaged', 'qty_damaged' => $this->qty_damaged],
            );
        }
    }
}
