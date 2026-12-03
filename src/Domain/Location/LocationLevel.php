<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Location;

use Nandan108\InvFlux\Exceptions\LocationException;

/**
 * One level of a structure of locations to create: the codes it holds, each repeated under every
 * location of the level above.
 *
 * Written as a **range** — a prefix, two ends, a step, a suffix: `r` `01`–`12` gives `r01`…`r12`, `L`
 * `A`–`D` gives `LA`…`LD` — or as a **list** of codes for places with no pattern (`cold`, `dry`). A
 * numeric range is zero-padded to a number of digits, given or else taken from how its first end is
 * written (`01`–`12` pads to two, `1`–`12` does not); a step of 2 takes every other one, as the odd side of an aisle does. Letter ranges run
 * over single letters of one case.
 *
 * A level may carry a **name**, which names every location it makes after what sets it apart: the
 * name "Aisle" on `a` `01`–`12` names them "Aisle 01" … "Aisle 12", and on a list, "Zone" names `cold`
 * "Zone cold". Without one, the locations it makes have no name.
 *
 * Every code is checked against {@see LocationCode} as it is made, every name against
 * {@see LocationCode::NAME_MAX_LENGTH}, and a level holds at most {@see MAX_CODES}.
 *
 * @api
 *
 * @psalm-immutable
 */
final class LocationLevel
{
    public const MAX_CODES = 1000;

    /** The most digits a number range may be padded to: more is never a location code. */
    public const MAX_DIGITS = 8;

    /**
     * @param non-empty-list<string> $codes
     * @param list<?string>          $names one per code, in the same order; null where the level has no name
     */
    private function __construct(public readonly array $codes, public readonly array $names)
    {
    }

    /**
     * @param int         $level  the level's position, 1 for the first, named in a refusal
     * @param string|null $name   what each location is named before its number or letter; blank for none
     * @param int|null    $digits the fewest digits a number is written with, zero-padded (`2`: `05`);
     *                            null to take it from how the first end is written. Ignored for letters.
     *
     * @throws LocationException
     */
    public static function range(int $level, string $prefix, string $from, string $to, int $step = 1, string $suffix = '', ?string $name = null, ?int $digits = null): self
    {
        $from = trim($from);
        $to = trim($to);
        if ($step < 1) {
            throw LocationException::invalidLevel($level, 'step');
        }

        $values = [];
        if (ctype_digit($from) && ctype_digit($to)) {
            if ((int) $from > (int) $to) {
                throw LocationException::invalidLevel($level, 'order');
            }
            if (intdiv((int) $to - (int) $from, $step) + 1 > self::MAX_CODES) {
                throw LocationException::invalidLevel($level, 'size');
            }
            if (null !== $digits && ($digits < 1 || $digits > self::MAX_DIGITS)) {
                throw LocationException::invalidLevel($level, 'digits');
            }
            $width = $digits ?? (\strlen($from) > 1 && str_starts_with($from, '0') ? \strlen($from) : 0);
            for ($n = (int) $from; $n <= (int) $to; $n += $step) {
                $values[] = str_pad((string) $n, $width, '0', \STR_PAD_LEFT);
            }
        } elseif (self::sameCaseLetters($from, $to)) {
            if (\ord($from) > \ord($to)) {
                throw LocationException::invalidLevel($level, 'order');
            }
            for ($c = \ord($from); $c <= \ord($to); $c += $step) {
                $values[] = \chr($c);
            }
        } else {
            throw LocationException::invalidLevel($level, 'bounds');
        }

        $prefix = trim($prefix);
        $suffix = trim($suffix);

        return self::checked(
            $level,
            array_map(static fn (string $v): string => $prefix.$v.$suffix, $values),
            $values,
            $name,
        );
    }

    /**
     * @param list<string> $codes blank entries are ignored
     * @param string|null  $name  what each location is named before its code; blank for none
     *
     * @throws LocationException
     */
    public static function list(int $level, array $codes, ?string $name = null): self
    {
        $codes = array_values(array_filter(array_map('trim', $codes), static fn (string $c): bool => '' !== $c));
        if ([] === $codes) {
            throw LocationException::invalidLevel($level, 'empty');
        }
        if (\count($codes) > self::MAX_CODES) {
            throw LocationException::invalidLevel($level, 'size');
        }

        return self::checked($level, $codes, $codes, $name);
    }

    /**
     * @param list<string> $codes
     * @param list<string> $values what sets each code apart, the same length: the part a name is followed by
     *
     * @throws LocationException
     */
    private static function checked(int $level, array $codes, array $values, ?string $name): self
    {
        $name = null === $name ? '' : trim($name);
        $seen = [];
        $out = [];
        $names = [];
        foreach ($codes as $i => $code) {
            $code = LocationCode::valid($code);
            $key = strtolower($code);
            if (isset($seen[$key])) {
                throw LocationException::duplicateCode($level, $code);
            }
            $seen[$key] = true;
            $out[] = $code;
            $names[] = '' === $name ? null : LocationCode::validName($name.' '.trim($values[$i] ?? $code));
        }
        if ([] === $out) {
            throw LocationException::invalidLevel($level, 'empty');
        }

        return new self($out, $names);
    }

    private static function sameCaseLetters(string $from, string $to): bool
    {
        return (1 === preg_match('/^[A-Z]$/', $from) && 1 === preg_match('/^[A-Z]$/', $to))
            || (1 === preg_match('/^[a-z]$/', $from) && 1 === preg_match('/^[a-z]$/', $to));
    }
}
