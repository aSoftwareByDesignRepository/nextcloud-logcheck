<?php

declare(strict_types=1);

namespace OCA\LogCheck\Tests\Integration;

use OCA\LogCheck\Service\OutboundMailRateLimitService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Test\TestCase;

/**
 * Live-DB proof that outbound-mail suppression is durable and concurrency-safe
 * at the database boundary rather than an in-memory/IP-only throttle.
 *
 * @group integration
 */
final class OutboundMailRateLimitIntegrationTest extends TestCase
{
	private string $actor = '';
	private OutboundMailRateLimitService $service;
	/** @var list<string> */
	private array $recipientKeys = [];

	protected function setUp(): void
	{
		parent::setUp();
		if (!class_exists(\OC::class) || !isset(\OC::$server)) {
			$this->markTestSkipped('Nextcloud runtime required');
		}
		$db = \OCP\Server::get(IDBConnection::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(strtotime('2026-12-25T02:00:00Z'));
		$this->service = new OutboundMailRateLimitService($db, $timeFactory);
		$this->actor = 'lck_mailtest_' . bin2hex(random_bytes(5));
	}

	protected function tearDown(): void
	{
		if (isset(\OC::$server) && $this->actor !== '') {
			try {
				$db = \OCP\Server::get(IDBConnection::class);
				foreach (['lck_mail_events', 'lck_mail_budget'] as $table) {
					$qb = $db->getQueryBuilder();
					$qb->delete($table)
						->where($qb->expr()->like('actor_user_id', $qb->createNamedParameter($this->actor . '%')));
					$qb->executeStatement();

					foreach ($this->recipientKeys as $recipientKey) {
						$qb = $db->getQueryBuilder();
						$qb->delete($table)
							->where($qb->expr()->eq('recipient_hash', $qb->createNamedParameter(hash('sha256', $recipientKey))));
						$qb->executeStatement();
					}

					$qb = $db->getQueryBuilder();
					$qb->delete($table)
						->where($qb->expr()->eq('entity_type', $qb->createNamedParameter('integration_entity')));
					$qb->executeStatement();
				}
			} catch (\Throwable) {
			}
		}
		parent::tearDown();
	}

	public function testExactDuplicateIsCollapsedAndReleaseAllowsOneRetry(): void
	{
		$recipient = $this->recipient('boss');
		$first = $this->service->reserve('integration', $this->actor, $recipient, 'same-edge', 'incident', 1001);
		self::assertNotNull($first);
		self::assertNull($this->service->reserve('integration', $this->actor, $recipient, 'same-edge', 'incident', 1001));

		$this->service->release($first);
		self::assertNotNull($this->service->reserve('integration', $this->actor, $recipient, 'same-edge', 'incident', 1001));
	}

	public function testActorRecipientHourlyBudgetIsPersistentAcrossServiceInstances(): void
	{
		$recipient = $this->recipient('boss');
		for ($i = 1; $i <= OutboundMailRateLimitService::MAX_PER_ACTOR_RECIPIENT_HOUR; $i++) {
			self::assertNotNull(
				$this->service->reserve('integration', $this->actor, $recipient, 'edge-' . $i, 'incident', 1000 + $i),
				'initial in-budget send must be allowed'
			);
		}

		$freshTimeFactory = $this->createMock(ITimeFactory::class);
		$freshTimeFactory->method('getTime')->willReturn(strtotime('2026-12-25T02:00:00Z'));
		$freshInstance = new OutboundMailRateLimitService(\OCP\Server::get(IDBConnection::class), $freshTimeFactory);
		self::assertNull(
			$freshInstance->reserve('integration', $this->actor, $recipient, 'edge-over-budget', 'incident', 1999),
			'a fresh service instance must still see the durable budget'
		);
		self::assertSame(
			OutboundMailRateLimitService::MAX_PER_ACTOR_RECIPIENT_HOUR,
			$this->readCounterScope('pair_hour', '2026122502', $this->actor, hash('sha256', $recipient)),
			'suppressed overflow must not spend the victim counter'
		);
	}

	public function testRecipientHourlyBudgetSpansDistinctActors(): void
	{
		$recipient = $this->recipient('shared-customer');
		for ($i = 1; $i <= OutboundMailRateLimitService::MAX_PER_RECIPIENT_HOUR; $i++) {
			self::assertNotNull($this->service->reserve(
				'integration', $this->actor . '_a' . $i, $recipient, 'recipient-edge-' . $i, 'incident', 2000 + $i
			));
		}
		self::assertNull($this->service->reserve(
			'integration', $this->actor . '_overflow', $recipient, 'recipient-edge-overflow', 'incident', 2999
		));
	}

	public function testActorHourlyBudgetIsEnforcedAtTheDurableCounterEdge(): void
	{
		$firstRecipient = $this->recipient('actor-r1');
		self::assertNotNull($this->service->reserve('integration', $this->actor, $firstRecipient, 'actor-edge-1', 'incident', 3001));
		$this->setCounterEdge('actor_hour', $this->actor, OutboundMailRateLimitService::MAX_PER_ACTOR_HOUR - 1);

		self::assertNotNull($this->service->reserve(
			'integration', $this->actor, $this->recipient('actor-r2'), 'actor-edge-2', 'incident', 3002
		), 'the counter edge itself must remain sendable');
		self::assertNull($this->service->reserve(
			'integration', $this->actor, $this->recipient('actor-r3'), 'actor-edge-3', 'incident', 3003
		), 'the first row beyond the actor budget must be suppressed');
		self::assertSame(
			OutboundMailRateLimitService::MAX_PER_ACTOR_HOUR,
			$this->readCounterScope('actor_hour', '2026122502', $this->actor, '-'),
			'suppressed actor overflow must not spend the victim counter'
		);
	}

	public function testEntityDailyBudgetSurvivesDedupeKeyMutation(): void
	{
		$entityId = random_int(100000, 999999);
		self::assertNotNull($this->service->reserve(
			'integration', $this->actor, $this->recipient('entity-r1'), 'entity-edge-1', 'integration_entity', $entityId
		));
		$this->setCounterEdge('entity_day', '-', OutboundMailRateLimitService::MAX_PER_ENTITY_DAY - 1, 'integration_entity', $entityId);

		self::assertNotNull($this->service->reserve(
			'integration', $this->actor . '_e2', $this->recipient('entity-r2'), 'entity-edge-2', 'integration_entity', $entityId
		), 'the counter edge itself must remain sendable');
		self::assertNull($this->service->reserve(
			'integration', $this->actor . '_e3', $this->recipient('entity-r3'), 'entity-edge-3', 'integration_entity', $entityId
		), 'mutating the dedupe key must not bypass the entity budget');
		self::assertSame(
			OutboundMailRateLimitService::MAX_PER_ENTITY_DAY,
			$this->readCounterScope('entity_day', '20261225', '-', '-', 'integration_entity', $entityId),
			'suppressed entity overflow must not spend the victim counter'
		);
	}

	private function readCounterScope(string $windowKind, string $windowKey, string $actorUserId, string $recipientHash, string $entityType = '-', ?int $entityId = null): ?int
	{
		$scopeHash = hash('sha256', implode("\x1f", [$windowKind, $windowKey, $actorUserId, $recipientHash, $entityType, (string)($entityId ?? 0)]));
		$db = \OCP\Server::get(IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->select('send_count')
			->from('lck_mail_budget')
			->where($qb->expr()->eq('scope_hash', $qb->createNamedParameter($scopeHash)));
		$value = $qb->executeQuery()->fetchOne();
		return is_numeric($value) ? (int)$value : null;
	}

	private function setCounterEdge(string $windowKind, string $actorUserId, int $count, string $entityType = '-', ?int $entityId = null): void
	{
		$db = \OCP\Server::get(IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->update('lck_mail_budget')
			->set('send_count', $qb->createNamedParameter($count, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('window_kind', $qb->createNamedParameter($windowKind)))
			->andWhere($qb->expr()->eq('actor_user_id', $qb->createNamedParameter($actorUserId)))
			->andWhere($qb->expr()->eq('entity_type', $qb->createNamedParameter($entityType)));
		if ($entityId === null) {
			$qb->andWhere($qb->expr()->isNull('entity_id'));
		} else {
			$qb->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId, IQueryBuilder::PARAM_INT)));
		}
		self::assertSame(1, $qb->executeStatement(), 'counter edge fixture must update exactly one durable row');
	}

	private function recipient(string $suffix): string
	{
		$key = 'user:' . $this->actor . ':' . $suffix . '@example.invalid';
		$this->recipientKeys[] = $key;
		return $key;
	}
}
