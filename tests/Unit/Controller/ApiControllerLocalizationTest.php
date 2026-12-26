<?php

declare(strict_types=1);

namespace OCA\LogCheck\Tests\Unit\Controller;

use OCA\LogCheck\Controller\ApiController;
use OCA\LogCheck\Exception\ValidationException;
use OCA\LogCheck\Service\AccessService;
use OCA\LogCheck\Service\AuditService;
use OCA\LogCheck\Service\ChannelDispatcher;
use OCA\LogCheck\Service\ChannelStateStore;
use OCA\LogCheck\Service\ChannelTestProof;
use OCA\LogCheck\Service\CursorStore;
use OCA\LogCheck\Service\InputCoercion;
use OCA\LogCheck\Service\LeaseService;
use OCA\LogCheck\Service\LogBackendService;
use OCA\LogCheck\Service\LogFileService;
use OCA\LogCheck\Service\PayloadBuilder;
use OCA\LogCheck\Service\SettingsService;
use OCA\LogCheck\Service\SsrfGuard;
use OCA\LogCheck\Service\StatusService;
use OCA\LogCheck\Service\WatchRunner;
use OCP\ICacheFactory;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IMemcache;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ApiControllerLocalizationTest extends TestCase
{
	private function germanCatalogL10n(): IL10N
	{
		/** @var array{translations: array<string, string>} $catalog */
		$catalog = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/de.json'), true, 512, JSON_THROW_ON_ERROR);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $catalog['translations'][$text] ?? $text);
		return $l10n;
	}

	private function controllerForBody(array $body, SettingsService $settings, IL10N $l10n, ?ICacheFactory $cacheFactory = null): ApiController
	{
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($body);
		$request->method('getRemoteAddress')->willReturn('198.51.100.20');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$access = $this->createMock(AccessService::class);
		$access->method('isNcAdmin')->with('admin')->willReturn(true);

		return new ApiController(
			$request,
			$session,
			$this->createMock(IUserManager::class),
			$access,
			$this->createMock(StatusService::class),
			$settings,
			$this->createMock(ChannelDispatcher::class),
			$this->createMock(ChannelStateStore::class),
			$this->createMock(PayloadBuilder::class),
			$this->createMock(LogBackendService::class),
			$this->createMock(CursorStore::class),
			$this->createMock(LeaseService::class),
			$this->createMock(WatchRunner::class),
			$cacheFactory ?? $this->createMock(ICacheFactory::class),
			$this->createMock(ChannelTestProof::class),
			$l10n,
			$this->createMock(LogFileService::class),
			$this->createMock(AuditService::class),
		);
	}

	private function settingsThrowing(ValidationException $exception): SettingsService
	{
		$settings = $this->createMock(SettingsService::class);
		$settings->method('save')->willThrowException($exception);
		return $settings;
	}

	private function atomicCacheFactory(): ICacheFactory
	{
		$cache = $this->createMock(IMemcache::class);
		$cache->method('add')->willReturn(true);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		return $factory;
	}

	public function testLocalizedStatusTranslatesLabelAndChannelErrors(): void
	{
		$status = $this->createMock(StatusService::class);
		$status->method('getStatus')->willReturn([
			'state' => 'watching',
			'label' => 'Watching',
			'error' => 'Stored channel secrets cannot be read. Re-enter webhook URLs.',
			'channels' => [
				'email' => [
					'enabled' => true,
					'disabled' => true,
					'last_error' => ChannelStateStore::ERR_MAIL,
				],
			],
			'secrets_readable' => false,
		]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static function (string $text): string {
			return 'TR:' . $text;
		});

		$ctrl = new ApiController(
			$this->createMock(IRequest::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IUserManager::class),
			$this->createMock(AccessService::class),
			$status,
			$this->createMock(SettingsService::class),
			$this->createMock(ChannelDispatcher::class),
			$this->createMock(ChannelStateStore::class),
			$this->createMock(PayloadBuilder::class),
			$this->createMock(LogBackendService::class),
			$this->createMock(CursorStore::class),
			$this->createMock(LeaseService::class),
			$this->createMock(WatchRunner::class),
			$this->createMock(ICacheFactory::class),
			$this->createMock(ChannelTestProof::class),
			$l10n,
			$this->createMock(LogFileService::class),
			$this->createMock(AuditService::class),
		);

		$method = new ReflectionMethod(ApiController::class, 'localizedStatus');
		/** @var array<string, mixed> $out */
		$out = $method->invoke($ctrl);

		self::assertSame('TR:Watching', $out['label']);
		self::assertSame('TR:Stored channel secrets cannot be read. Re-enter webhook URLs.', $out['error']);
		self::assertSame('TR:' . ChannelStateStore::ERR_MAIL, $out['channels']['email']['last_error']);
	}

	public function testSsrfValidationResponseUsesCatalogForMessageAndFields(): void
	{
		try {
			(new SsrfGuard())->assertAllowed('http://127.0.0.1:8080/hook', false);
			self::fail('SSRF guard must reject a pinned private address');
		} catch (ValidationException $e) {
			$validation = $e;
		}

		$ctrl = $this->controllerForBody(
			['expected_version' => 1, 'settings' => ['channels' => ['webhook' => ['url' => 'http://127.0.0.1:8080/hook']]]],
			$this->settingsThrowing($validation),
			$this->germanCatalogL10n(),
		);
		$res = $ctrl->saveSettings();
		$data = $res->getData();

		self::assertSame(422, $res->getStatus());
		self::assertSame('LCK_INVALID_URL', $data['error']);
		self::assertSame('Die Webhook-URL ist nicht erlaubt.', $data['message']);
		self::assertSame(['url' => 'Die Webhook-URL ist nicht erlaubt.'], $data['fields']);
	}

	public function testInputCoercionValidationResponseUsesCatalogForMessageAndFields(): void
	{
		try {
			InputCoercion::asBool('maybe', 'watch_enabled');
			self::fail('Input coercion must reject non-boolean text');
		} catch (ValidationException $e) {
			$validation = $e;
		}

		$ctrl = $this->controllerForBody(
			['expected_version' => 1, 'settings' => ['watch_enabled' => 'maybe']],
			$this->settingsThrowing($validation),
			$this->germanCatalogL10n(),
		);
		$res = $ctrl->saveSettings();
		$data = $res->getData();

		self::assertSame(422, $res->getStatus());
		self::assertSame('LCK_VALIDATION', $data['error']);
		self::assertSame('Ungültiger Wert.', $data['message']);
		self::assertSame(['watch_enabled' => 'Muss wahr oder falsch sein.'], $data['fields']);
	}

	public function testInvalidEmailResponseUsesCatalogForInlineFieldError(): void
	{
		$ctrl = $this->controllerForBody(
			['expected_version' => 1, 'email' => 'not-an-email'],
			$this->createMock(SettingsService::class),
			$this->germanCatalogL10n(),
			$this->atomicCacheFactory(),
		);
		$res = $ctrl->turnOnAlerts();
		$data = $res->getData();

		self::assertSame(422, $res->getStatus());
		self::assertSame('LCK_VALIDATION', $data['error']);
		self::assertSame('Bitte geben Sie eine gültige E-Mail-Adresse ein.', $data['message']);
		self::assertSame(['email' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.'], $data['fields']);
	}

	public function testUnknownValidationMsgidFallsBackUnchanged(): void
	{
		$validation = new ValidationException('Unanticipated boundary detail.', ['field' => 'Unanticipated boundary detail.']);
		$ctrl = $this->controllerForBody(
			['expected_version' => 1, 'settings' => ['watch_enabled' => true]],
			$this->settingsThrowing($validation),
			$this->germanCatalogL10n(),
		);
		$res = $ctrl->saveSettings();
		$data = $res->getData();

		self::assertSame('Unanticipated boundary detail.', $data['message']);
		self::assertSame(['field' => 'Unanticipated boundary detail.'], $data['fields']);
	}

}
