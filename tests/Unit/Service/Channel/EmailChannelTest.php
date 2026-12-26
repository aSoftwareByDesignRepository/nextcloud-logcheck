<?php

declare(strict_types=1);

namespace OCA\LogCheck\Tests\Unit\Service\Channel;

use OCA\LogCheck\Exception\MailSuppressedException;
use OCA\LogCheck\Service\Channel\EmailChannel;
use OCA\LogCheck\Service\OutboundMailRateLimitService;
use OCP\IL10N;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class EmailChannelTest extends TestCase
{
	/** @var IMailer&MockObject */
	private IMailer $mailer;
	/** @var OutboundMailRateLimitService&MockObject */
	private OutboundMailRateLimitService $rateLimit;
	private EmailChannel $channel;

	protected function setUp(): void
	{
		$this->mailer = $this->createMock(IMailer::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('n')->willReturn('HealthCheck: errors');
		$this->rateLimit = $this->createMock(OutboundMailRateLimitService::class);
		$this->channel = new EmailChannel($this->mailer, $l10n, $this->rateLimit);
	}

	public function testReservesExactEdgeBeforeSmtpDispatch(): void
	{
		$dispatched = false;
		$this->rateLimit->expects(self::once())->method('reserve')
			->with(
				'alert_digest',
				'system:watch',
				'ops@example.org',
				self::callback(static fn (string $key): bool => $key === "evt-42ops@example.org"),
				'log_watch',
				1,
				'203.0.113.10',
			)
			->willReturnCallback(function () use (&$dispatched): string {
				self::assertFalse($dispatched, 'SMTP dispatch happened before the durable reservation');
				return 'evt-hash';
			});

		$message = $this->messageExpectingRecipient('ops@example.org');
		$this->mailer->expects(self::once())->method('createMessage')->willReturn($message);
		$this->mailer->expects(self::once())->method('send')->with($message)
			->willReturnCallback(function () use (&$dispatched): array {
				$dispatched = true;
				return [];
			});

		$this->channel->send([
			'event_id' => 'evt-42',
			'total_matched' => 2,
			'by_level' => ['3' => 2],
		], ['OPS@example.org '], null, '203.0.113.10');
		self::assertTrue($dispatched);
	}

	public function testDuplicateOrOverBudgetEdgeCollapsesBeforeSmtpDispatch(): void
	{
		$this->rateLimit->expects(self::once())->method('reserve')->willReturn(null);
		$this->mailer->expects(self::never())->method('createMessage');
		$this->mailer->expects(self::never())->method('send');
		$this->rateLimit->expects(self::never())->method('release');

		$this->expectException(MailSuppressedException::class);
		$this->channel->send(['event_id' => 'evt-duplicate', 'total_matched' => 1], ['ops@example.org']);
	}

	public function testDefiniteSmtpExceptionReleasesExactEdgeAndRethrows(): void
	{
		$this->rateLimit->expects(self::once())->method('reserve')->willReturn('evt-hash');
		$this->rateLimit->expects(self::once())->method('release')->with('evt-hash');
		$message = $this->messageExpectingRecipient('ops@example.org');
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('send')->willThrowException(new \RuntimeException('smtp down'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('smtp down');
		$this->channel->send(['event_id' => 'evt-retry', 'total_matched' => 1], ['ops@example.org']);
	}

	public function testBackendReportedRecipientFailureReleasesExactEdge(): void
	{
		$this->rateLimit->expects(self::once())->method('reserve')->willReturn('evt-hash');
		$this->rateLimit->expects(self::once())->method('release')->with('evt-hash');
		$message = $this->messageExpectingRecipient('ops@example.org');
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('send')->willReturn(['ops@example.org']);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Email could not be sent. Check mail settings.');
		$this->channel->send(['event_id' => 'evt-partial', 'total_matched' => 1], ['ops@example.org']);
	}

	public function testPayloadCannotOverrideTrustedRemoteAddr(): void
	{
		$this->rateLimit->expects(self::once())->method('reserve')
			->with(
				'alert_digest',
				'system:watch',
				'ops@example.org',
				self::anything(),
				'log_watch',
				1,
				'198.51.100.24',
			)
			->willReturn('evt-hash');
		$message = $this->messageExpectingRecipient('ops@example.org');
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->expects(self::once())->method('send')->willReturn([]);

		$this->channel->send([
			'event_id' => 'evt-remote-trust',
			'total_matched' => 1,
			'remote_addr' => '203.0.113.199',
		], ['ops@example.org'], null, '198.51.100.24');
	}

	public function testHumanTestPayloadUsesActorAndChannelTestEntityEdge(): void
	{
		$this->rateLimit->expects(self::once())->method('reserve')
			->with(
				'channel_test',
				'alice',
				'ops@example.org',
				"test-1ops@example.org",
				'channel_test',
				1,
			)
			->willReturn('evt-hash');
		$message = $this->messageExpectingRecipient('ops@example.org');
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->expects(self::once())->method('send')->willReturn([]);

		$this->channel->send([
			'event_id' => 'test-1',
			'total_matched' => 1,
		], ['ops@example.org'], 'alice');
	}

	public function testDuplicateRecipientsInOneDispatchAreNormalisedBeforeReserving(): void
	{
		$this->rateLimit->expects(self::once())->method('reserve')->willReturn('evt-hash');
		$message = $this->messageExpectingRecipient('ops@example.org');
		$this->mailer->expects(self::once())->method('createMessage')->willReturn($message);
		$this->mailer->expects(self::once())->method('send')->willReturn([]);

		$this->channel->send(['event_id' => 'evt-1', 'total_matched' => 1], ['ops@example.org', ' OPS@example.org ']);
	}

	private function messageExpectingRecipient(string $recipient): IMessage
	{
		$message = $this->createMock(IMessage::class);
		$message->expects(self::once())->method('setTo')->with([$recipient => $recipient])->willReturnSelf();
		$message->method('setSubject')->willReturnSelf();
		$message->method('setPlainBody')->willReturnSelf();
		return $message;
	}
}
