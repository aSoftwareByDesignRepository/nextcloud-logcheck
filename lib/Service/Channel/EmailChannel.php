<?php

declare(strict_types=1);

namespace OCA\LogCheck\Service\Channel;

use OCA\LogCheck\Exception\MailSuppressedException;
use OCA\LogCheck\Service\OutboundMailRateLimitService;
use OCP\IL10N;
use OCP\Mail\IMailer;

final class EmailChannel
{
	private const SYSTEM_ACTOR = 'system:watch';

	public function __construct(
		private readonly IMailer $mailer,
		private readonly IL10N $l10n,
		private readonly OutboundMailRateLimitService $outboundMailRateLimit,
	) {
	}

	/**
	 * @param array<string, mixed> $payload
	 * @param list<string> $recipients
	 */
	public function send(array $payload, array $recipients, ?string $actorUserId = null, string $remoteAddr = ''): void
	{
		$recipients = $this->normalizeRecipients($recipients);
		if ($recipients === []) {
			throw new \RuntimeException('Email could not be sent. Check mail settings.');
		}

		$total = (int)($payload['total_matched'] ?? 0);
		$subject = $this->l10n->n(
			'HealthCheck: %n new error',
			'HealthCheck: %n new errors',
			$total
		);
		$body = $this->formatBody($payload);
		$kind = $this->mailKind($payload);
		$actor = $this->actorUserId($actorUserId);
		[$entityType, $entityId] = $this->entityEdge($kind);
		$remoteAddr = trim((string)($payload['remote_addr'] ?? $remoteAddr));
		$sent = 0;
		$suppressed = 0;

		foreach ($recipients as $recipient) {
			$reservation = $this->outboundMailRateLimit->reserve(
				$kind,
				$actor,
				$recipient,
				$this->dedupeKey($payload, $recipient),
				$entityType,
				$entityId,
				$remoteAddr,
			);
			if ($reservation === null) {
				// Duplicate, over budget, or durable guard unavailable: suppress only
				// this recipient's mail leg. The log/watch workflow must continue.
				$suppressed++;
				continue;
			}

			try {
				$message = $this->mailer->createMessage();
				$message->setTo([$recipient => $recipient]);
				$message->setSubject($subject);
				$message->setPlainBody($body);
				$failedRecipients = $this->mailer->send($message);
				if ($failedRecipients !== []) {
					throw new \RuntimeException('Email could not be sent. Check mail settings.');
				}
				$sent++;
			} catch (\Throwable $e) {
				// A definite SMTP failure must not burn the exact edge: a later retry
				// may send once, while the already-incremented counters stay conservative.
				$this->outboundMailRateLimit->release($reservation);
				throw $e;
			}
		}

		if ($sent === 0 && $suppressed > 0) {
			throw new MailSuppressedException('Email was not sent because the outgoing mail limit was reached. Try again later.');
		}
	}

	/** @param array<string, mixed> $payload */
	private function formatBody(array $payload): string
	{
		$lines = [];
		$lines[] = 'HealthCheck alert';
		$lines[] = 'Total matched: ' . (int)($payload['total_matched'] ?? 0);
		$lines[] = 'Total muted: ' . (int)($payload['total_muted'] ?? 0);
		if (!empty($payload['truncated'])) {
			$lines[] = 'Note: results were truncated.';
		}
		$byLevel = $payload['by_level'] ?? [];
		if (is_array($byLevel)) {
			foreach ($byLevel as $level => $count) {
				$lines[] = 'Level ' . $level . ': ' . $count;
			}
		}
		$byApp = $payload['by_app'] ?? [];
		if (is_array($byApp)) {
			foreach ($byApp as $app => $count) {
				$lines[] = 'App ' . $app . ': ' . $count;
			}
		}
		if (!empty($payload['deep_link'])) {
			$lines[] = 'Details: ' . (string)$payload['deep_link'];
		}
		foreach (($payload['top_fingerprints'] ?? []) as $fp) {
			if (!is_array($fp)) {
				continue;
			}
			$sample = $fp['sample_message'] ?? null;
			if (is_string($sample) && $sample !== '') {
				$app = (string)($fp['app'] ?? '');
				$lines[] = 'Sample' . ($app !== '' ? " ($app)" : '') . ': ' . mb_substr($sample, 0, 200);
			}
		}
		return implode("\n", $lines);
	}

	/**
	 * @param list<string> $recipients
	 * @return list<string>
	 */
	private function normalizeRecipients(array $recipients): array
	{
		$out = [];
		foreach ($recipients as $recipient) {
			if (!is_string($recipient)) {
				continue;
			}
			$recipient = strtolower(trim($recipient));
			if ($recipient !== '' && !in_array($recipient, $out, true)) {
				$out[] = $recipient;
			}
		}
		return $out;
	}

	/** @param array<string, mixed> $payload */
	private function mailKind(array $payload): string
	{
		$kind = trim((string)($payload['mail_kind'] ?? ''));
		if ($kind !== '') {
			return mb_substr($kind, 0, 64);
		}
		$eventId = (string)($payload['event_id'] ?? '');
		return str_starts_with($eventId, 'test-') ? 'channel_test' : 'alert_digest';
	}

	private function actorUserId(?string $actorUserId): string
	{
		$actor = trim((string)$actorUserId);
		return mb_substr($actor !== '' ? $actor : self::SYSTEM_ACTOR, 0, 64);
	}

	/**
	 * @return array{0:string,1:int}
	 */
	private function entityEdge(string $kind): array
	{
		return [$kind === 'channel_test' ? 'channel_test' : 'log_watch', 1];
	}

	/**
	 * Stable retry edge: the watch/run event id plus recipient. Payloads without
	 * an event id fall back to a content hash with volatile fields removed —
	 * never a timestamp-only key.
	 *
	 * @param array<string, mixed> $payload
	 */
	private function dedupeKey(array $payload, string $recipient): string
	{
		$recipient = strtolower(trim($recipient));
		$eventId = trim((string)($payload['event_id'] ?? ''));
		if ($eventId !== '') {
			return $eventId . "" . $recipient;
		}

		$stable = $payload;
		unset($stable['generated_at'], $stable['instance'], $stable['deep_link'], $stable['actor_user_id']);
		$json = json_encode($stable, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		return 'payload:' . hash('sha256', is_string($json) ? $json : serialize($stable)) . "" . $recipient;
	}
}
