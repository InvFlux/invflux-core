<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Exceptions;

use Nandan108\InvFlux\Domain\Procurement\ReceivingSessionLine;

/**
 * A count line written over a figure the writer's screen was not showing.
 *
 * Every screen on a count refreshes on a timer, so the box a worker types into can be a little
 * behind: someone else may have counted the line, cleared it, or changed it since. The write named the
 * version it meant to replace, the line has moved on, and replacing it anyway would discard a count
 * nobody on this screen has seen.
 *
 * Carries the line as it stands now — null when it has no row at all — so the caller can show the
 * worker the current figure and who entered it. Writing again against that version replaces it.
 *
 * @api
 */
final class StaleReceivingLineException extends InvFluxException
{
    public function __construct(
        public readonly int $sessionId,
        public readonly int $subjectId,
        public readonly ?ReceivingSessionLine $current,
    ) {
        parent::__construct(sprintf('Line %d of count %d changed since it was read.', $subjectId, $sessionId));
    }
}
