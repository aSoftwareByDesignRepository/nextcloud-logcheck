<?php

declare(strict_types=1);

namespace OCA\LogCheck\Tests\Unit\Service;

use OCA\LogCheck\Service\OutboundMailRateLimitService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class OutboundMailRateLimitServiceTest extends TestCase
{
	private ITimeFactory $timeFactory;

	protected function setUp(): void
	{
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturn(strtotime('2026-12-25T02:00:00Z'));
	}

	public function testSuccessfulReserveWrapsEventAndConditionalCountersInOneTransaction(): void
	{
		$expr = new RecordingExpr();
		$qbs = array_map(fn (): IQueryBuilder => $this->counterUpdateQb(1, $expr), range(1, 4));
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('commit');
		$db->expects(self::never())->method('rollBack');
		$db->expects(self::exactly(4))->method('getQueryBuilder')->willReturnOnConsecutiveCalls(...$qbs);
		$db->method('inTransaction')->willReturn(false);

		$inserts = [];
		$db->method('insertIgnoreConflict')->willReturnCallback(static function (string $table, array $values) use (&$inserts): int {
			$inserts[] = [$table, $values];
			return 1;
		});

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		$token = $service->reserve('alert_digest', 'alice', 'OPS@example.org', 'evt-1', '');

		self::assertNotNull($token);
		self::assertCount(1, $inserts);
		self::assertSame('lck_mail_events', $inserts[0][0]);
		self::assertSame(hash('sha256', 'ops@example.org'), $inserts[0][1]['recipient_hash']);
		self::assertSame([18, 24, 120, 720], array_column($expr->ltCalls, 1), 'every committed counter must be conditional on its own budget edge');
	}

	public function testReserveAppliesIpHourAndIpDayBudgetsWhenRemoteAddrProvided(): void
	{
		$expr = new RecordingExpr();
		$qbs = array_map(fn (): IQueryBuilder => $this->counterUpdateQb(1, $expr), range(1, 6));
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('commit');
		$db->expects(self::never())->method('rollBack');
		$db->expects(self::exactly(6))->method('getQueryBuilder')->willReturnOnConsecutiveCalls(...$qbs);
		$db->method('inTransaction')->willReturn(false);

		$inserts = [];
		$db->method('insertIgnoreConflict')->willReturnCallback(static function (string $table, array $values) use (&$inserts): int {
			$inserts[] = [$table, $values];
			return 1;
		});

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		$token = $service->reserve('alert_digest', 'alice', 'OPS@example.org', 'evt-1', '', null, '85.13.155.92');

		self::assertNotNull($token);
		self::assertCount(1, $inserts);
		// Verify IP hour and day counters are incremented
		$expectedLtCalls = [18, 24, 120, 720, 24, 720]; // pair_hour, recipient_hour, actor_hour, actor_day, ip_hour, ip_day
		self::assertSame($expectedLtCalls, array_column($expr->ltCalls, 1));
	}

	public function testIpBudgetRowsPersistAggregateHashNeverRawIp(): void
	{
		$expr = new RecordingExpr();
		$qbs = array_map(fn (): IQueryBuilder => $this->counterUpdateQb(0, $expr), range(1, 6));
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturn(false);
		$db->expects(self::exactly(6))->method('getQueryBuilder')->willReturnOnConsecutiveCalls(...$qbs);

		$inserts = [];
		$db->method('insertIgnoreConflict')->willReturnCallback(static function (string $table, array $values) use (&$inserts): int {
			$inserts[] = [$table, $values];
			return 1;
		});

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNotNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-ip-privacy', '', null, '203.0.113.10'));

		$ipRows = array_values(array_filter($inserts, static fn (array $row): bool => in_array($row[1]['window_kind'] ?? '', ['ip_hour', 'ip_day'], true)));
		self::assertCount(2, $ipRows);
		foreach ($ipRows as [, $values]) {
			self::assertSame('-', $values['actor_user_id']);
			self::assertSame(hash('sha256', '203.0.113.10'), $values['recipient_hash']);
			self::assertStringNotContainsString('203.0.113.10', json_encode($values) ?: '');
		}
	}

	public function testInvalidRemoteAddrCannotMintUnlimitedIpBuckets(): void
	{
		$expr = new RecordingExpr();
		$qbs = array_map(fn (): IQueryBuilder => $this->counterUpdateQb(1, $expr), range(1, 4));
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturn(false);
		$db->expects(self::exactly(4))->method('getQueryBuilder')->willReturnOnConsecutiveCalls(...$qbs);
		$db->method('insertIgnoreConflict')->willReturn(1);

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNotNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-invalid-ip', '', null, ' attacker-controlled-text '));
		self::assertSame([18, 24, 120, 720], array_column($expr->ltCalls, 1), 'invalid remote text must degrade to no IP bucket, not a unique bucket');
	}

	public function testReserveWithoutRemoteAddrSkipsIpBudgets(): void
	{
		$expr = new RecordingExpr();
		$qbs = array_map(fn (): IQueryBuilder => $this->counterUpdateQb(1, $expr), range(1, 4));
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('commit');
		$db->expects(self::never())->method('rollBack');
		$db->expects(self::exactly(4))->method('getQueryBuilder')->willReturnOnConsecutiveCalls(...$qbs);
		$db->method('inTransaction')->willReturn(false);

		$inserts = [];
		$db->method('insertIgnoreConflict')->willReturnCallback(static function (string $table, array $values) use (&$inserts): int {
			$inserts[] = [$table, $values];
			return 1;
		});

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		$token = $service->reserve('alert_digest', 'alice', 'OPS@example.org', 'evt-1', '', null, '');

		self::assertNotNull($token);
		self::assertCount(1, $inserts);
		// Verify no ip_hour/ip_day counters are incremented
		$expectedLtCalls = [18, 24, 120, 720]; // pair_hour, recipient_hour, actor_hour, actor_day
		self::assertSame($expectedLtCalls, array_column($expr->ltCalls, 1));
	}

	public function testExactDuplicateRollsBackAndDoesNotSpendAnyCounter(): void
	{
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('rollBack');
		$db->expects(self::never())->method('commit');
		$db->expects(self::never())->method('getQueryBuilder');
		$db->method('inTransaction')->willReturn(false);
		$db->method('insertIgnoreConflict')->willReturn(0);

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-duplicate'));
	}

	public function testOverBudgetRollsBackAndDoesNotInsertOrIncrementASuppressedAttempt(): void
	{
		$expr = new RecordingExpr();
		$firstUpdate = $this->counterUpdateQb(0, $expr);
		$retryUpdate = $this->counterUpdateQb(0, $expr);

		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('rollBack');
		$db->expects(self::never())->method('commit');
		$db->expects(self::exactly(2))->method('getQueryBuilder')->willReturnOnConsecutiveCalls($firstUpdate, $retryUpdate);
		$db->method('inTransaction')->willReturn(false);

		$inserts = [];
		$insertResults = [1, 0];
		$db->method('insertIgnoreConflict')->willReturnCallback(static function (string $table, array $values) use (&$inserts, &$insertResults): int {
			$inserts[] = $table;
			return array_shift($insertResults) ?? 0;
		});

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-over-budget'));
		self::assertSame(['lck_mail_events', 'lck_mail_budget'], $inserts);
		self::assertSame([18, 18], array_column($expr->ltCalls, 1), 'the first denied pair edge must still use the conditional budget predicate');
	}

	public function testStorageFailureIsFailClosedAndNeverFailsCallerWorkflow(): void
	{
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('rollBack');
		$db->method('inTransaction')->willReturnOnConsecutiveCalls(false, true);
		$db->method('insertIgnoreConflict')->willThrowException(new \RuntimeException('db down'));

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-db-down'));
	}

	public function testBeginFailureIsAlsoFailClosed(): void
	{
		$db = $this->createMock(IDBConnection::class);
		$db->method('beginTransaction')->willThrowException(new \RuntimeException('no transaction'));
		$db->method('inTransaction')->willReturn(false);
		$db->expects(self::never())->method('rollBack');
		$db->expects(self::never())->method('insertIgnoreConflict');

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-no-transaction'));
	}

	public function testOuterTransactionSuppressesBeforeAnyDurableWrite(): void
	{
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturn(true);
		$db->expects(self::never())->method('beginTransaction');
		$db->expects(self::never())->method('insertIgnoreConflict');
		$db->expects(self::never())->method('getQueryBuilder');

		$service = new OutboundMailRateLimitService($db, $this->timeFactory);
		self::assertNull($service->reserve('alert_digest', 'alice', 'ops@example.org', 'evt-outer-txn'));
	}

	/** @param IQueryBuilder&MockObject $qb */
	private function counterUpdateQb(int $result, RecordingExpr $expr): IQueryBuilder
	{
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('update')->with('lck_mail_budget')->willReturnSelf();
		$qb->method('set')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->method('executeStatement')->willReturn($result);
		return $qb;
	}
}

final class RecordingExpr
{
	/** @var list<array{0:mixed,1:mixed}> */
	public array $ltCalls = [];

	public function eq(mixed $x, mixed $y): string
	{
		return 'eq';
	}

	public function lt(mixed $x, mixed $y): string
	{
		$this->ltCalls[] = [$x, $y];
		return 'lt';
	}
}