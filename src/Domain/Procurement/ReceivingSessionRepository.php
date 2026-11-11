<?php

declare(strict_types=1);

namespace Nandan108\InvFlux\Domain\Procurement;

/**
 * Repository contract for reception work in progress. Implemented by a storage adapter
 * (`invflux-storage-mysql` MysqlDomainStore).
 *
 * Deliberately its own contract rather than methods on {@see PurchaseOrderRepository}. A session
 * belongs to the act of receiving, not to the purchase order that occasioned it — a receipt can
 * answer a shipment notice, or no document at all — and a contract that said otherwise would keep
 * asserting the coupling that {@see ReceivingSession} exists to remove.
 *
 * @api
 */
interface ReceivingSessionRepository
{
    /**
     * The open session against a purchase order, or null when nobody has staged anything.
     *
     * Takes a PO id rather than a ref-type/id pair so that resolving the `purchase_order` ref type
     * stays inside the store, exactly as {@see PurchaseOrderRepository::receiptsForPurchaseOrder()}
     * does. A caller that had to look the discriminator up itself would be reimplementing storage.
     */
    public function receivingSessionForPurchaseOrder(int $poId): ?ReceivingSession;

    /**
     * The open sessions for many purchase orders at once, keyed by PO id and omitting those with
     * none — the bulk form, for a listing that would otherwise ask once per row.
     *
     * @param list<int> $poIds
     *
     * @return array<int, ReceivingSession>
     */
    public function receivingSessionsForPurchaseOrders(array $poIds): array;

    /**
     * A session by its own id — the way a reception with no source document is addressed, since
     * such sessions share a null ref and so cannot be told apart by what they point at.
     */
    public function findReceivingSession(int $id): ?ReceivingSession;

    /**
     * The session opened by the request carrying this client token, if one was — how a retried
     * create finds the session its first attempt already opened ({@see ReceivingSession::$open_key}).
     */
    public function findReceivingSessionByOpenKey(string $openKey): ?ReceivingSession;

    /**
     * Every reception currently in progress, newest activity first.
     *
     * The receiving surface's landing list: what is being counted right now, and by whom. Every row
     * in the table *is* an open session — a session is deleted when the receipt built from it is
     * committed, so "open" is the absence of a status column rather than a value in one.
     *
     * @param int $limit hard ceiling on the rows returned; a store with more receptions open than
     *                   this has a housekeeping problem the list cannot fix by growing
     *
     * @return list<ReceivingSession>
     */
    public function openReceivingSessions(int $limit = 100): array;

    /** Persist a new or edited session. */
    public function saveReceivingSession(ReceivingSession $session): ReceivingSession;

    /**
     * Write one line of a count, in place of the figure the writer's screen last showed.
     *
     * Only this line's row is touched, so workers counting different products never overwrite each
     * other. `$expectedVersion` is the {@see ReceivingSessionLine::$version} the screen last saw, or
     * null when it saw no row for this product; a line that has moved on since is refused rather than
     * replaced. A cleared line is written like any other, with `qty_received` null.
     *
     * The session must already exist: a line belongs to one.
     *
     * @throws \Nandan108\InvFlux\Exceptions\StaleReceivingLineException when the line is no longer at
     *                                                                   `$expectedVersion`; carries it as it stands
     */
    public function stageReceivingLine(ReceivingSessionLine $line, ?int $expectedVersion): ReceivingSessionLine;

    /**
     * Add units to one line of a count — what a scan does: each scan is one more unit, whoever else
     * is counting the same product.
     *
     * Atomic, and names no version: an increment cannot overwrite anyone's figure, so there is
     * nothing for it to be stale against. It does move the line's version on, so an absolute write
     * prepared before it is still refused. A line with no row, or a cleared one, starts from zero;
     * damaged units are untouched. Answers the line as stored.
     *
     * Not idempotent by design: a caller must not retry one whose outcome it does not know, since a
     * retry of one that landed counts the units twice.
     *
     * @param int $add how many units, at least 1
     */
    public function addToReceivingLine(int $sessionId, int $subjectId, int $add, ?int $userId): ReceivingSessionLine;

    /**
     * Every line of a count, cleared ones included, in product order.
     *
     * @return list<ReceivingSessionLine>
     */
    public function receivingSessionLines(int $sessionId): array;

    /**
     * The lines of a count written at or after `$since` — what a screen asks for when it refreshes,
     * cleared lines included, so a clear reaches every screen as surely as a count does.
     *
     * At-or-after rather than after: a caller that sets its next `$since` a little behind the server's
     * clock re-reads a line or two rather than ever missing one, and a line read twice is harmless,
     * since each carries its whole figure.
     *
     * @return list<ReceivingSessionLine>
     */
    public function receivingSessionLinesChangedSince(int $sessionId, \DateTimeImmutable $since): array;

    /**
     * How many lines hold a count on each of many sessions, keyed by session id; a session with none
     * is omitted. Cleared lines do not count. The bulk form, for a listing.
     *
     * @param list<int> $sessionIds
     *
     * @return array<int, int>
     */
    public function countedLinesForSessions(array $sessionIds): array;

    /**
     * Discard a session. Called once the receipt built from it is committed, and safe to call for
     * one that is already gone: a session is work in progress, so losing the row is the intended
     * end state and never an error to report.
     */
    public function deleteReceivingSession(int $id): void;
}
