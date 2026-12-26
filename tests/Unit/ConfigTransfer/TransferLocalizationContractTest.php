<?php

declare(strict_types=1);

namespace OCA\LogCheck\Tests\Unit\ConfigTransfer;

use OCA\LogCheck\ConfigTransfer\TransferHooks;
use OCA\LogCheck\Exception\ValidationException;
use OCA\LogCheck\Service\AccessService;
use OCA\LogCheck\Service\AuditService;
use OCA\LogCheck\Service\ChannelTestProof;
use OCA\LogCheck\Service\MuteRegexValidator;
use OCA\LogCheck\Service\SettingsService;
use OCA\LogCheck\Service\TopologyGuard;
use OCA\LogCheck\Service\UpgradeBackupService;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class TransferLocalizationContractTest extends TestCase
{
	private function hooks(): TransferHooks
	{
		return new TransferHooks(
			$this->createMock(SettingsService::class),
			$this->createMock(AccessService::class),
			$this->createMock(MuteRegexValidator::class),
			$this->createMock(TopologyGuard::class),
			$this->createMock(ChannelTestProof::class),
			$this->createMock(UpgradeBackupService::class),
			$this->createMock(AuditService::class),
			$this->createMock(IUserManager::class),
			$this->createMock(LoggerInterface::class),
		);
	}

	public function testTransferInputCoercionDenialCarriesCatalogMsgids(): void
	{
		try {
			$this->hooks()->writeMirrored(['watch_enabled' => 'perhaps']);
			self::fail('invalid transfer boolean must be rejected');
		} catch (ValidationException $e) {
			self::assertSame('Invalid value.', $e->getMessage());
			self::assertSame(['watch_enabled' => 'Must be true or false.'], $e->getFieldErrors());
		}

		/** @var array{translations: array<string, string>} $catalog */
		$catalog = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/de.json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Ungültiger Wert.', $catalog['translations']['Invalid value.'] ?? null);
		self::assertSame('Muss wahr oder falsch sein.', $catalog['translations']['Must be true or false.'] ?? null);
		self::assertSame('LCK_VALIDATION', $this->hooks()->validateValue('watch_enabled', 'perhaps'));
	}
}
