<?php

declare(strict_types=1);

namespace OCA\LogCheck\Service;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Persistent outbound-mail abuse boundary.
 *
 * HealthCheck alert/test mail is post-commit workflow, but it must not be
 * convertible into unbounded SMTP fanout. Reservations are durable database
 * state: one exact recipient-visible edge is written before dispatch, while
 * actor/recipient/entity counters are incremented atomically. Guard failure
 * suppresses only the email leg; it never fails the underlying log/watch workflow.
 *
 * IP-based rate limiting prevents mail-bombing by varying log content. Each
 * validated remote IP gets its own hashed budget bucket, bounded independently
 * of event fingerprints, so an attacker cannot bypass limits by varying log
 * payloads.
 */
class OutboundMailRateLimitService
{
	/** Sentinel dimension used to aggregate a counter across actor/recipient. */
	private const AGGREGATE_ACTOR = '-';
	private const AGGREGATE_RECIPIENT = '-';

	public const MAX_PER_ACTOR_RECIPIENT_HOUR = 18;
	public const MAX_PER_RECIPIENT_HOUR = 24;
	public const MAX_PER_ACTOR_HOUR = 120;
	public const MAX_PER_ACTOR_DAY = 720;
	public const MAX_PER_ENTITY_DAY = 288;
	// IP-based budgets (new, independent of event fingerprints).
	public const MAX_PER_IP_HOUR = 24;
	public const MAX_PER_IP_DAY = 720;

	private const EVENT_RETENTION_SECONDS = 7 * 24 * 3600;
	private const BUDGET_RETENTION_SECONDS = 3 * 24 * 3600;

	public function __construct(
		private readonly IDBConnection $db,
		private readonly ITimeFactory $timeFactory,
		private readonly ?LoggerInterface $logger = null,
	) {
	}

	/**
	 * Reserve permission to send one email. Returns the release token, or null
	 * when the edge is a duplicate, over budget, or the durable guard is
	 * unavailable. The caller must invoke release() when SMTP send fails.
	 *
	 * Counter increments are conditional and transactional: suppressed attempts
	 * do not spend the victim's budget, while committed sends cannot exceed it
	 * even when two workers race at the counter edge.
	 */
	public function reserve(
		string $kind,
		string $actorUserId,
		string $recipientKey,
		string $dedupeKey,
		string $entityType = '',
		?int $entityId = null,
		string $remoteAddr = '',
	): ?string {
		$kind = trim($kind);
		$actorUserId = trim($actorUserId);
		$recipientKey = strtolower(trim($recipientKey));
		$dedupeKey = trim($dedupeKey);
		$remoteAddr = trim($remoteAddr);
		if ($remoteAddr !== '' && filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
			// Never let caller/log-controlled text mint unlimited IP buckets.
			$remoteAddr = '';
		}
		if ($kind === '' || $actorUserId === '' || $recipientKey === '' || $dedupeKey === '') {
			return null;
		}

		$recipientHash = hash('sha256', $recipientKey);
		$ipHash = $remoteAddr !== '' ? hash('sha256', $remoteAddr) : '';
		$eventHash = hash('sha256', implode("\x1f", [$kind, $actorUserId, $recipientHash, $dedupeKey, $ipHash]));
		$now = $this->timeFactory->getTime();
		$hourKey = gmdate('YmdH', $now);
		$dayKey = gmdate('Ymd', $now);
		$entityType = trim($entityType);

		try {
			if ($this->db->inTransaction()) {
				// SMTP dispatch is a post-commit side effect. Joining a caller's
				// transaction cannot provide the promised durable pre-dispatch edge:
				// a later outer rollback would erase the counters after mail left.
				$this->logger?->warning('logcheck: outbound mail guard refused reservation inside an outer transaction', [
					'app' => 'logcheck',
					'kind' => $kind,
				]);
				return null;
			}
			$this->db->beginTransaction();
			if (!$this->insertEvent($eventHash, $kind, $actorUserId, $recipientHash, $entityType, $entityId)) {
				$this->db->rollBack();
				return null;
			}

			$overBudget = null;
			if ($entityType !== '' && $entityId !== null
				&& !$this->incrementCounterWithinBudget('entity_day', $dayKey, self::AGGREGATE_ACTOR, self::AGGREGATE_RECIPIENT, self::MAX_PER_ENTITY_DAY, $entityType, $entityId)) {
				$overBudget = 'entity_day';
			}
			if ($overBudget === null
				&& !$this->incrementCounterWithinBudget('pair_hour', $hourKey, $actorUserId, $recipientHash, self::MAX_PER_ACTOR_RECIPIENT_HOUR)) {
				$overBudget = 'pair_hour';
			}
			if ($overBudget === null
				&& !$this->incrementCounterWithinBudget('recipient_hour', $hourKey, self::AGGREGATE_ACTOR, $recipientHash, self::MAX_PER_RECIPIENT_HOUR)) {
				$overBudget = 'recipient_hour';
			}
			if ($overBudget === null
				&& !$this->incrementCounterWithinBudget('actor_hour', $hourKey, $actorUserId, self::AGGREGATE_RECIPIENT, self::MAX_PER_ACTOR_HOUR)) {
				$overBudget = 'actor_hour';
			}
			if ($overBudget === null
				&& !$this->incrementCounterWithinBudget('actor_day', $dayKey, $actorUserId, self::AGGREGATE_RECIPIENT, self::MAX_PER_ACTOR_DAY)) {
				$overBudget = 'actor_day';
			}
			if ($overBudget === null && $ipHash !== '' && !$this->incrementCounterWithinBudget('ip_hour', $hourKey, self::AGGREGATE_ACTOR, $ipHash, self::MAX_PER_IP_HOUR)) {
				$overBudget = 'ip_hour';
			}
			if ($overBudget === null && $ipHash !== '' && !$this->incrementCounterWithinBudget('ip_day', $dayKey, self::AGGREGATE_ACTOR, $ipHash, self::MAX_PER_IP_DAY)) {
				$overBudget = 'ip_day';
			}

			if ($overBudget !== null) {
				$this->db->rollBack();
				$this->logger?->warning('logcheck: outbound mail budget exceeded; suppressing mail', [
					'app' => 'logcheck',
					'kind' => $kind,
					'actor' => $actorUserId,
					'entityType' => $entityType,
					'entityId' => $entityId,
					'overBudget' => $overBudget,
				]);
				return null;
			}

			$this->db->commit();
			return $eventHash;
		} catch (\Throwable $e) {
			try {
				if ($this->db->inTransaction()) {
					$this->db->rollBack();
				}
			} catch (\Throwable) {
				// Preserve the original storage failure; the reservation is already fail-closed.
			}
			$this->logger?->warning('logcheck: outbound mail guard unavailable; suppressing mail', [
				'app' => 'logcheck',
				'exception' => $e,
			]);
			return null;
		}
	}

	/** Release a reservation after a definite SMTP failure so a later retry can send. */
	public function release(string $eventHash): void
	{
		// best-effort: secondary release failure must not corrupt the caller op.
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->delete('lck_mail_events')
				->where($qb->expr()->eq('event_hash', $qb->createNamedParameter($eventHash)));
			$qb->executeStatement();
		} catch (\Throwable $e) {
			$this->logger?->warning('logcheck: outbound mail reservation release failed', [
				'app' => 'logcheck',
				'exception' => $e,
			]);
		}
	}

	/** Reap old idempotency/counter rows. Retention exceeds every budget window. */
	public function purgeExpiredRows(): int
	{
		$now = $this->timeFactory->getTime();
		$eventCutoff = gmdate('Y-m-d H:i:s', $now - self::EVENT_RETENTION_SECONDS);
		$budgetCutoff = gmdate('Y-m-d H:i:s', $now - self::BUDGET_RETENTION_SECONDS);
		$deleted = 0;
		// best-effort: janitorial sweep, next retention run retries.
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->delete('lck_mail_events')
				->where($qb->expr()->lt('created_at', $qb->createNamedParameter($eventCutoff)));
			$deleted += $qb->executeStatement();

			$qb = $this->db->getQueryBuilder();
			$qb->delete('lck_mail_budget')
				->where($qb->expr()->lt('updated_at', $qb->createNamedParameter($budgetCutoff)));
			$deleted += $qb->executeStatement();
		} catch (\Throwable $e) {
			$this->logger?->warning('logcheck: outbound mail guard cleanup failed', [
				'app' => 'logcheck',
				'exception' => $e,
			]);
		}
		return $deleted;
	}

	private function insertEvent(
		string $eventHash,
		string $kind,
		string $actorUserId,
		string $recipientHash,
		string $entityType,
		?int $entityId,
	): bool {
		return $this->db->insertIgnoreConflict('lck_mail_events', [
			'event_hash' => $eventHash,
			'kind' => mb_substr($kind, 0, 64),
			'actor_user_id' => mb_substr($actorUserId, 0, 64),
			'recipient_hash' => $recipientHash,
			'entity_type' => mb_substr($entityType !== '' ? $entityType : '-', 0, 32),
			'entity_id' => $entityId,
			'created_at' => gmdate('Y-m-d H:i:s', $this->timeFactory->getTime()),
		]) === 1;
	}

	/**
	 * Increment one counter only while it remains inside its budget. The UPDATE
	 * predicate is the concurrency control: at most one racer can consume the
	 * final slot, and rows already at the cap are not incremented by suppressed
	 * retries. insertIgnoreConflict closes the row-creation race without relying
	 * on a transaction-poisoning duplicate exception.
	 */
	private function incrementCounterWithinBudget(
		string $windowKind,
		string $windowKey,
		string $actorUserId,
		string $recipientHash,
		int $limit,
		string $counterEntityType = '-',
		?int $counterEntityId = null,
	): bool {
		$scopeHash = hash('sha256', implode("\x1f", [$windowKind, $windowKey, $actorUserId, $recipientHash, $counterEntityType, (string)($counterEntityId ?? 0)]));
		$now = gmdate('Y-m-d H:i:s', $this->timeFactory->getTime());

		for ($attempt = 0; $attempt < 2; $attempt++) {
			$qb = $this->db->getQueryBuilder();
			$qb->update('lck_mail_budget')
				->set('send_count', $qb->createFunction('send_count + 1'))
				->set('updated_at', $qb->createNamedParameter($now))
				->where($qb->expr()->eq('scope_hash', $qb->createNamedParameter($scopeHash)))
				->andWhere($qb->expr()->lt('send_count', $qb->createNamedParameter($limit, IQueryBuilder::PARAM_INT)));
			if ($qb->executeStatement() === 1) {
				return true;
			}

			if ($attempt === 1) {
				return false;
			}

			$inserted = $this->db->insertIgnoreConflict('lck_mail_budget', [
				'scope_hash' => $scopeHash,
				'actor_user_id' => mb_substr($actorUserId, 0, 64),
				'recipient_hash' => $recipientHash,
				'window_kind' => $windowKind,
				'window_key' => $windowKey,
				'send_count' => 1,
				'entity_type' => mb_substr($counterEntityType !== '' ? $counterEntityType : '-', 0, 32),
				'entity_id' => $counterEntityId,
				'updated_at' => $now,
			]);
			if ($inserted === 1) {
				return true;
			}
			// A concurrent creator won the insert race. Retry the conditional
			// increment once against the now-visible row.
		}

		return false;
	}

}
