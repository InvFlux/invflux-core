<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

use Nandan108\Attrecord\Attribute\Column;
use Nandan108\Attrecord\Attribute\Index;
use Nandan108\Attrecord\Attribute\LockTier;
use Nandan108\Attrecord\Attribute\Relation;
use Nandan108\Attrecord\Attribute\Table;
use Nandan108\Attrecord\Attribute\UniqueKey;
use Nandan108\Attrecord\Enum\ColumnType;
use Nandan108\Attrecord\Enum\ForeignKeyAction;
use Nandan108\Attrecord\Enum\RelationType;
use Nandan108\Attrecord\Exception\RecordValidationException;
use Nandan108\Attrecord\Record;

/**
 * A place in the merchant's store where products are usually kept: a warehouse, a zone, an aisle, a
 * shelf, a bin — whatever the merchant names, nested as deep as their layout goes.
 *
 * **A domain location is not a `loc` dimension value.** No stock is recorded against it: it says
 * where a product is usually found, and a picker may find it elsewhere. Stock per location belongs to
 * an inventory dimension; an add-on that holds stock per bin links each domain location to its
 * dimension value in a table of its own, keyed to this row's id.
 *
 * Each location carries a short **code**, unique among its siblings, and its full **path** is the
 * codes of its ancestors and itself joined with `/` (`zb/a3/r08`). The path is derived, stored so that
 * uniqueness and ordering are the database's to enforce, and rewritten for the whole subtree whenever
 * a code or a parent changes. Everything that points at a location points at its **id**, never its
 * code or path, so renaming and moving orphan nothing.
 *
 * **Retired, never deleted.** {@see $archived_at} hides a location from pickers and filters while its
 * product links and its id stay valid; a retired path still binds, so re-creating it is a restore.
 *
 * @api
 *
 * @psalm-suppress PossiblyUnusedProperty Properties are hydrated by attrecord from row data.
 */
#[Table(name: 'invflux_locations')]
#[LockTier(53)]
#[UniqueKey('uniq_path', columns: ['path'])]
#[Index('idx_parent', columns: ['parent_id'])]
final class Location extends Record
{
    /** The entity type a location's merchant-typed name is translated under, keyed by its id. */
    public const LABEL_ENTITY = 'location';

    #[Column(ColumnType::IntUnsigned, autoIncrement: true)]
    public ?int $id = null;

    /** The enclosing location; null for a top-level one. */
    #[Column(ColumnType::IntUnsigned, nullable: true)]
    public ?int $parent_id = null;

    /** The merchant's short label for this level (`r08`), unique among siblings. See {@see LocationCode}. */
    #[Column(ColumnType::VarChar, length: LocationCode::MAX_LENGTH)]
    public string $code = '';

    /** An optional display name (`Cold room`), for the levels that have one. */
    #[Column(ColumnType::VarChar, length: LocationCode::NAME_MAX_LENGTH, nullable: true)]
    public ?string $name = null;

    #[Column(ColumnType::Text, nullable: true)]
    public ?string $description = null;

    /** Derived: the ancestors' codes and this one's, joined with `/`. Unique, retired rows included. */
    #[Column(ColumnType::VarChar, length: 64)]
    public string $path = '';

    /**
     * Derived from {@see $path} by {@see LocationCode::sortKey()}: the order siblings and paths list in.
     * Padding digit runs lengthens it: a 48-byte path of single digits between dots keys to 263 bytes,
     * hence the width.
     */
    #[Column(ColumnType::VarChar, length: 512)]
    public string $sort_key = '';

    #[Column(ColumnType::DateTime, precision: 6, nullable: true)]
    public ?\DateTimeImmutable $archived_at = null;

    #[Column(ColumnType::DateTime, precision: 6)]
    public ?\DateTimeImmutable $created_at = null;

    #[Column(ColumnType::DateTime, precision: 6)]
    public ?\DateTimeImmutable $updated_at = null;

    /**
     * Restrict, not cascade: a location is retired rather than deleted, and a row that still has
     * children must never vanish from under them.
     */
    #[Relation(
        RelationType::ManyToOne,
        class: self::class,
        foreignKey: 'parent_id',
        onDelete: ForeignKeyAction::Restrict,
    )]
    public ?Location $parent = null;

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
        if ('' === $this->code || '' === $this->path || '' === $this->sort_key) {
            throw new RecordValidationException(
                'Location.code, .path and .sort_key must all be set; build the row through SaveLocation.',
                ['field' => 'code'],
            );
        }
        if (null !== $this->parent_id && $this->parent_id === $this->id) {
            throw new RecordValidationException('A location cannot be its own parent.', ['field' => 'parent_id']);
        }
    }

    public function isArchived(): bool
    {
        return null !== $this->archived_at;
    }
}
