<?php

declare(strict_types=1);

namespace Tests\Domain\Procurement;

use Nandan108\Attrecord\Exception\RecordValidationException;
use Nandan108\InvFlux\Domain\Procurement\ReceivingSessionLine;
use PHPUnit\Framework\TestCase;

/**
 * A count line holds a figure, or a cleared one; damaged units are part of what was received.
 */
final class ReceivingSessionLineTest extends TestCase
{
    public function testACountedLineIsWellFormed(): void
    {
        $line = ReceivingSessionLine::newWith(['session_id' => 1, 'subject_id' => 7, 'qty_received' => 5, 'qty_damaged' => 2]);

        $line->validate();
        self::assertTrue($line->isCounted());
    }

    /** Zero is a count — "checked, none arrived" — not a cleared line. */
    public function testZeroReceivedIsACount(): void
    {
        $line = ReceivingSessionLine::newWith(['session_id' => 1, 'subject_id' => 7, 'qty_received' => 0]);

        $line->validate();
        self::assertTrue($line->isCounted());
    }

    public function testAClearedLineCountsNothing(): void
    {
        $line = ReceivingSessionLine::newWith(['session_id' => 1, 'subject_id' => 7, 'qty_received' => null]);

        $line->validate();
        self::assertFalse($line->isCounted());
    }

    public function testDamagedCannotExceedReceived(): void
    {
        $this->expectException(RecordValidationException::class);
        $this->expectExceptionMessageMatches('/cannot exceed/');

        ReceivingSessionLine::newWith(['session_id' => 1, 'subject_id' => 7, 'qty_received' => 2, 'qty_damaged' => 3])->validate();
    }

    public function testAClearedLineCarriesNoDamage(): void
    {
        $this->expectException(RecordValidationException::class);
        $this->expectExceptionMessageMatches('/counts nothing/');

        ReceivingSessionLine::newWith(['session_id' => 1, 'subject_id' => 7, 'qty_received' => null, 'qty_damaged' => 1])->validate();
    }

    public function testALineBelongsToASessionAndAProduct(): void
    {
        $this->expectException(RecordValidationException::class);

        ReceivingSessionLine::newWith(['session_id' => 0, 'subject_id' => 7, 'qty_received' => 1])->validate();
    }
}
