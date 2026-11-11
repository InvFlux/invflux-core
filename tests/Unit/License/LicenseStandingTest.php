<?php

declare(strict_types=1);

namespace Tests\Unit\License;

use Nandan108\InvFlux\License\LicenseStanding;
use Nandan108\InvFlux\License\LicenseState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The three classes an add-on runtime ranks a feature's providers by.
 */
final class LicenseStandingTest extends TestCase
{
    /** @return iterable<string, array{LicenseState, LicenseStanding}> */
    public static function states(): iterable
    {
        yield 'active is paid' => [LicenseState::Active, LicenseStanding::Paid];
        yield 'lapsed (in grace) is paid' => [LicenseState::Lapsed, LicenseStanding::Paid];
        yield 'canceled (until paid-through) is paid' => [LicenseState::Canceled, LicenseStanding::Paid];
        yield 'frozen (runs its captured manifest) is paid' => [LicenseState::Frozen, LicenseStanding::Paid];
        yield 'trial is provisional' => [LicenseState::Trial, LicenseStanding::Provisional];
        yield 'revoked is none' => [LicenseState::Revoked, LicenseStanding::None];
    }

    #[DataProvider('states')]
    public function testEveryStateMapsToOneStanding(LicenseState $state, LicenseStanding $expected): void
    {
        self::assertSame($expected, LicenseStanding::fromState($state));
    }

    public function testEveryStateIsCovered(): void
    {
        // A state added to the enum without a mapping fails here, not as an unhandled match at runtime.
        foreach (LicenseState::cases() as $state) {
            self::assertInstanceOf(LicenseStanding::class, LicenseStanding::fromState($state));
        }
    }

    public function testPaidOutranksProvisionalWhichOutranksNone(): void
    {
        self::assertGreaterThan(LicenseStanding::Provisional->rank(), LicenseStanding::Paid->rank());
        self::assertGreaterThan(LicenseStanding::None->rank(), LicenseStanding::Provisional->rank());
    }
}
