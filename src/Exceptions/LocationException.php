<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Exceptions;

/**
 * A change to the store's locations, or to where a product is kept, that cannot be made as asked.
 *
 * Each refusal carries a {@see reason()} a caller can branch on — to say it in the merchant's own
 * language, or to answer with the right status — and the facts that explain it in {@see context()},
 * since the message is written for a log, not for a screen.
 *
 * @api
 */
final class LocationException extends InvFluxException
{
    public const NOT_FOUND = 'not_found';
    public const EMPTY_CODE = 'empty_code';
    public const CODE_TOO_LONG = 'code_too_long';
    public const INVALID_CODE = 'invalid_code';
    public const NAME_TOO_LONG = 'name_too_long';
    public const PATH_TAKEN = 'path_taken';
    public const PATH_TOO_LONG = 'path_too_long';
    public const TOO_DEEP = 'too_deep';
    public const CYCLE = 'cycle';
    public const PARENT_ARCHIVED = 'parent_archived';
    public const ARCHIVED = 'archived';
    public const REFUSED = 'refused';
    public const UNKNOWN_SUBJECT = 'unknown_subject';
    public const DUPLICATE_LINK = 'duplicate_link';
    public const TOO_MANY_LINKS = 'too_many_links';
    public const NOTE_TOO_LONG = 'note_too_long';
    public const LOCATION_ARCHIVED = 'location_archived';
    public const INVALID_LEVEL = 'invalid_level';
    public const DUPLICATE_CODE = 'duplicate_code';
    public const TOO_MANY = 'too_many';

    private string $reason = '';

    /** @var array<string, scalar|null> */
    private array $context = [];

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * The facts behind the refusal: the offending code or path, the limit it broke, the location or
     * subject it concerns. Keys depend on {@see reason()}.
     *
     * @return array<string, scalar|null>
     */
    public function context(): array
    {
        return $this->context;
    }

    public static function notFound(int $id): self
    {
        return self::because(self::NOT_FOUND, sprintf('No location %d.', $id), ['locationId' => $id]);
    }

    public static function emptyCode(): self
    {
        return self::because(self::EMPTY_CODE, 'A location needs a code.');
    }

    public static function codeTooLong(string $code, int $max): self
    {
        return self::because(self::CODE_TOO_LONG, sprintf('Location code "%s" is over %d characters.', $code, $max), ['code' => $code, 'max' => $max]);
    }

    public static function invalidCode(string $code): self
    {
        return self::because(
            self::INVALID_CODE,
            sprintf('Location code "%s" may hold only letters, digits, ".", "_" and "-", and must start with a letter or digit.', $code),
            ['code' => $code],
        );
    }

    public static function nameTooLong(int $max): self
    {
        return self::because(self::NAME_TOO_LONG, sprintf('A location name is at most %d characters.', $max), ['max' => $max]);
    }

    /** Another location, retired ones included, already has this path; a retired one is restored, not re-created. */
    public static function pathTaken(string $path, int $holderId, bool $holderArchived): self
    {
        return self::because(
            self::PATH_TAKEN,
            sprintf('Location "%s" already exists%s.', $path, $holderArchived ? ' (archived — restore it instead)' : ''),
            ['path' => $path, 'locationId' => $holderId, 'archived' => $holderArchived],
        );
    }

    /**
     * The path, or the longest path below it, would pass the budget that keeps room for mirroring into
     * an inventory dimension.
     */
    public static function pathTooLong(string $path, int $length, int $max): self
    {
        return self::because(
            self::PATH_TOO_LONG,
            sprintf('Location path "%s" would reach %d characters below it; the limit is %d.', $path, $length, $max),
            ['path' => $path, 'length' => $length, 'max' => $max],
        );
    }

    public static function tooDeep(int $depth, int $max): self
    {
        return self::because(self::TOO_DEEP, sprintf('Locations nest at most %d levels; this would make %d.', $max, $depth), ['depth' => $depth, 'max' => $max]);
    }

    /** A location cannot move under itself or one of its own sublocations. */
    public static function cycle(int $id, int $parentId): self
    {
        return self::because(self::CYCLE, sprintf('Location %d cannot move under %d, which is itself or one of its sublocations.', $id, $parentId), ['locationId' => $id, 'parentId' => $parentId]);
    }

    public static function parentArchived(int $parentId): self
    {
        return self::because(self::PARENT_ARCHIVED, sprintf('Location %d is archived; restore it first.', $parentId), ['parentId' => $parentId]);
    }

    public static function archived(int $id, ?string $path = null): self
    {
        return self::because(
            self::ARCHIVED,
            sprintf('Location %s is archived; restore it before changing it or adding below it.', $path ?? (string) $id),
            ['locationId' => $id, 'path' => $path],
        );
    }

    /**
     * A level of a structure to create cannot be read: `detail` says why — `bounds` (the two ends are
     * not both numbers or both single letters of one case), `order` (the first comes after the last),
     * `step` (below 1), `size` (more codes than one level may hold), `empty` (a list with no code).
     */
    public static function invalidLevel(int $level, string $detail): self
    {
        return self::because(self::INVALID_LEVEL, sprintf('Level %d cannot be read (%s).', $level, $detail), ['level' => $level, 'detail' => $detail]);
    }

    /** A level lists the same code twice, compared without case: the two would be one location. */
    public static function duplicateCode(int $level, string $code): self
    {
        return self::because(self::DUPLICATE_CODE, sprintf('Level %d lists "%s" twice.', $level, $code), ['level' => $level, 'code' => $code]);
    }

    /** More new locations than one run may create — a guard against a mistyped range. */
    public static function tooMany(int $count, int $max): self
    {
        return self::because(self::TOO_MANY, sprintf('This would create %d locations; one run creates at most %d.', $count, $max), ['count' => $count, 'max' => $max]);
    }

    /** A rule contributed by an extension refused the change; its message says why. */
    public static function refused(string $rule, string $message): self
    {
        return self::because(self::REFUSED, $message, ['rule' => $rule]);
    }

    public static function unknownSubject(int $subjectId): self
    {
        return self::because(self::UNKNOWN_SUBJECT, sprintf('No subject %d.', $subjectId), ['subjectId' => $subjectId]);
    }

    public static function duplicateLink(int $subjectId, int $locationId): self
    {
        return self::because(self::DUPLICATE_LINK, sprintf('Location %d is listed twice for subject %d.', $locationId, $subjectId), ['subjectId' => $subjectId, 'locationId' => $locationId]);
    }

    public static function tooManyLinks(int $subjectId, int $count, int $max): self
    {
        return self::because(self::TOO_MANY_LINKS, sprintf('Subject %d is given %d locations; the limit is %d.', $subjectId, $count, $max), ['subjectId' => $subjectId, 'count' => $count, 'max' => $max]);
    }

    public static function noteTooLong(int $subjectId, int $max): self
    {
        return self::because(self::NOTE_TOO_LONG, sprintf('A location note is at most %d characters (subject %d).', $max, $subjectId), ['subjectId' => $subjectId, 'max' => $max]);
    }

    /** An archived location can stay where it is in a product's list, but cannot be added to one. */
    public static function locationArchived(int $subjectId, int $locationId): self
    {
        return self::because(self::LOCATION_ARCHIVED, sprintf('Location %d is archived and cannot be given to subject %d.', $locationId, $subjectId), ['subjectId' => $subjectId, 'locationId' => $locationId]);
    }

    /** @param array<string, scalar|null> $context */
    private static function because(string $reason, string $message, array $context = []): self
    {
        $e = new self($message);
        $e->reason = $reason;
        $e->context = $context;

        return $e;
    }
}
