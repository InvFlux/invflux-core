<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

use Nandan108\Attrecord\Attribute\Column;
use Nandan108\Attrecord\Attribute\Index;
use Nandan108\Attrecord\Attribute\LockTier;
use Nandan108\Attrecord\Attribute\PrimaryKey;
use Nandan108\Attrecord\Attribute\Relation;
use Nandan108\Attrecord\Attribute\Table;
use Nandan108\Attrecord\Enum\ColumnType;
use Nandan108\Attrecord\Enum\ForeignKeyAction;
use Nandan108\Attrecord\Enum\RelationType;
use Nandan108\Attrecord\Exception\RecordValidationException;
use Nandan108\Attrecord\Record;
use Nandan108\InvFlux\Domain\Subject\Subject;

/**
 * One place a product (a subject) is usually kept, ranked among the others and annotated.
 *
 * The row *is* the pair: a product is at a location or it is not. `preference` ranks a product's
 * locations, 1 being the first preferred, the one a walk through the store stops at; the ranks of one
 * subject run 1..n with no gap, which {@see \Nandan108\InvFlux\Application\Location\SetSubjectLocations}
 * maintains. The `note` is the merchant's word on finding it there ("bottom shelf, behind the
 * cartons"), and sits on the link rather than the product because a product kept in two places needs
 * one for each.
 *
 * **Never read this table to answer "where is this product?"** A variation with no row of its own is
 * kept where its parent product is; {@see SubjectLocationReader::effectiveFor()} applies that rule, and
 * a direct read shows such a variation as unlocated.
 *
 * Kept pairs are updated in place, never deleted and re-inserted, so data an add-on keys to a pair
 * survives a re-ranking.
 *
 * @api
 *
 * @psalm-suppress PossiblyUnusedProperty Properties are hydrated by attrecord from row data.
 */
#[Table(name: 'invflux_subject_locations')]
#[PrimaryKey(columns: ['subject_id', 'location_id'])]
#[LockTier(54)]
#[Index('idx_location', columns: ['location_id'])]
final class SubjectLocation extends Record
{
    public const NOTE_MAX_LENGTH = 255;

    #[Column(ColumnType::IntUnsigned)]
    public int $subject_id = 0;

    #[Column(ColumnType::IntUnsigned)]
    public int $location_id = 0;

    /**
     * The link's rank: 1 = first preferred, contiguous per subject. Named `preference` because `RANK`
     * is a reserved word in MySQL 8 (though not in MariaDB), so an unquoted `rank` in hand-written SQL
     * would pass on one server and fail on the other.
     */
    #[Column(ColumnType::SmallIntUnsigned, default: 1)]
    public int $preference = 1;

    #[Column(ColumnType::VarChar, length: self::NOTE_MAX_LENGTH, nullable: true)]
    public ?string $note = null;

    #[Column(ColumnType::DateTime, precision: 6)]
    public ?\DateTimeImmutable $created_at = null;

    #[Column(ColumnType::DateTime, precision: 6)]
    public ?\DateTimeImmutable $updated_at = null;

    #[Relation(
        RelationType::ManyToOne,
        class: Subject::class,
        foreignKey: 'subject_id',
        onDelete: ForeignKeyAction::Cascade,
    )]
    public ?Subject $subject = null;

    /** Restrict: locations are retired, never deleted, so a link never loses its target. */
    #[Relation(
        RelationType::ManyToOne,
        class: Location::class,
        foreignKey: 'location_id',
        onDelete: ForeignKeyAction::Restrict,
    )]
    public ?Location $location = null;

    #[\Override]
    public function beforeSave(): void
    {
        $now = new \DateTimeImmutable();
        $this->updated_at = $now;
        if (null === $this->created_at) {
            $this->created_at = $now;
        }
    }

    #[\Override]
    public function validate(): void
    {
        if ($this->subject_id <= 0 || $this->location_id <= 0) {
            throw new RecordValidationException(
                'SubjectLocation.subject_id and .location_id must be positive integers.',
                ['field' => $this->subject_id <= 0 ? 'subject_id' : 'location_id'],
            );
        }
        if ($this->preference < 1) {
            throw new RecordValidationException('SubjectLocation.preference starts at 1.', ['field' => 'preference']);
        }
    }
}
