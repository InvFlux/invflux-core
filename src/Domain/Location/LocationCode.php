<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * The rules a location's code and path obey, and the sort key derived from a path.
 *
 * A code is one level's label: letters, digits, `.`, `_` and `-`, starting with a letter or digit,
 * at most {@see MAX_LENGTH} characters. `/` is the path separator and so never part of a code.
 *
 * **The path budget is {@see PATH_MAX_LENGTH} bytes, below what the column holds.** A location may be
 * mirrored into a hierarchical inventory dimension whose value code is the full path under a root
 * prefix (`oh/`, `oh/main/`) and is itself capped at 64 bytes; holding the domain path to 48 leaves
 * that prefix its room, so mirroring never has to shorten a merchant's codes.
 *
 * **The sort key orders paths naturally**: lower-cased, each run of digits left-padded to
 * {@see DIGIT_PAD} so `r4 < r08 < r10`, and levels joined by a space, which sorts below every
 * character a code may hold, so a location's sublocations list right after it and before its next
 * sibling. The transform works level by level, so the key of a path's prefix is a prefix of its key:
 * a subtree's keys can be rewritten by replacing that prefix alone.
 *
 * @api
 */
final class LocationCode
{
    public const MAX_LENGTH = 16;

    public const NAME_MAX_LENGTH = 100;

    public const PATH_MAX_LENGTH = 48;

    /** How many levels a tree may hold, a guard against runaway nesting rather than a layout rule. */
    public const MAX_DEPTH = 8;

    public const SEPARATOR = '/';

    public const DIGIT_PAD = 10;

    private const PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

    /**
     * The code trimmed, or the refusal saying what is wrong with it.
     *
     * @throws LocationException
     */
    public static function valid(string $code): string
    {
        $code = trim($code);
        if ('' === $code) {
            throw LocationException::emptyCode();
        }
        if (\strlen($code) > self::MAX_LENGTH) {
            throw LocationException::codeTooLong($code, self::MAX_LENGTH);
        }
        if (1 !== preg_match(self::PATTERN, $code)) {
            throw LocationException::invalidCode($code);
        }

        return $code;
    }

    /**
     * The display name trimmed, null when blank.
     *
     * @throws LocationException
     */
    public static function validName(?string $name): ?string
    {
        $name = null === $name ? '' : trim($name);
        if ('' === $name) {
            return null;
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw LocationException::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }

    /** The path of a location with this code under a parent of this path (null for top level). */
    public static function path(?string $parentPath, string $code): string
    {
        return null === $parentPath ? $code : $parentPath.self::SEPARATOR.$code;
    }

    public static function sortKey(string $path): string
    {
        $levels = [];
        foreach (explode(self::SEPARATOR, strtolower($path)) as $level) {
            $levels[] = (string) preg_replace_callback(
                '/\d+/',
                static function (array $digits): string {
                    $trimmed = ltrim($digits[0], '0');

                    return str_pad('' === $trimmed ? '0' : $trimmed, self::DIGIT_PAD, '0', \STR_PAD_LEFT);
                },
                $level,
            );
        }

        return implode(' ', $levels);
    }
}
