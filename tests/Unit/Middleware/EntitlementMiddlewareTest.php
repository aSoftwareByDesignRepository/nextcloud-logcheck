<?php

declare(strict_types=1);

namespace OCA\LogCheck\Tests\Unit\Middleware;

use OCA\LogCheck\Controller\ApiController;
use OCA\LogCheck\Controller\PageController;
use OCA\LogCheck\Exception\ForbiddenException;
use OCA\LogCheck\Middleware\EntitlementMiddleware;
use OCA\LogCheck\Service\AccessService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Momos: door checks are not optional — every Page/Api entry must fail closed.
 */
class EntitlementMiddlewareTest extends TestCase
{
	private function middleware(AccessService $access, ?IUser $user, string $pathInfo = '/apps/logcheck/api/status', ?LoggerInterface $logger = null, ?IL10N $l10n = null): EntitlementMiddleware
	{
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn($pathInfo);
		$url = $this->createMock(IURLGenerator::class);
		$url->method('linkToRoute')->willReturn('/apps/files/');
		if ($l10n === null) {
			$l10n = $this->createMock(IL10N::class);
			$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		}
		return new EntitlementMiddleware($session, $access, $url, $request, $logger ?? $this->createMock(LoggerInterface::class), $l10n);
	}

	private function germanCatalogL10n(): IL10N
	{
		/** @var array{translations: array<string, string>} $catalog */
		$catalog = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/de.json'), true, 512, JSON_THROW_ON_ERROR);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $catalog['translations'][$text] ?? $text);
		return $l10n;
	}

	public function testUnauthenticatedApiThrowsForbidden(): void
	{
		$access = $this->createMock(AccessService::class);
		$access->expects(self::never())->method('assertEntitled');
		$api = $this->createMock(ApiController::class);
		$mw = $this->middleware($access, null);
		$this->expectException(ForbiddenException::class);
		$mw->beforeController($api, 'getStatus');
	}

	public function testNonEntitledUserThrowsForbidden(): void
	{
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$access = $this->createMock(AccessService::class);
		$access->expects(self::once())->method('assertEntitled')->with('bob')
			->willThrowException(new ForbiddenException('Not authorized.'));
		$api = $this->createMock(ApiController::class);
		$mw = $this->middleware($access, $user);
		$this->expectException(ForbiddenException::class);
		$mw->beforeController($api, 'getSettings');
	}

	public function testEntitledUserPasses(): void
	{
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$access = $this->createMock(AccessService::class);
		$access->expects(self::once())->method('assertEntitled')->with('admin');
		$page = $this->createMock(PageController::class);
		$mw = $this->middleware($access, $user, '/apps/logcheck/home');
		$mw->beforeController($page, 'home');
		// Entitlement ran once for the entitled UID — that is the real assertion (expectException would fail the negative cases).
		self::assertSame('admin', $user->getUID());
	}

	public function testIgnoresNonHealthCheckControllers(): void
	{
		$access = $this->createMock(AccessService::class);
		$access->expects(self::never())->method('assertEntitled');
		$other = $this->createMock(Controller::class);
		$mw = $this->middleware($access, null);
		$mw->beforeController($other, 'index');
		// Never() on assertEntitled is the assertion; keep a type probe so the test can fail if the controller mock is wrong.
		self::assertInstanceOf(Controller::class, $other);
	}

	public function testAfterExceptionReturnsJsonForApi(): void
	{
		$access = $this->createMock(AccessService::class);
		$api = $this->createMock(ApiController::class);
		$mw = $this->middleware($access, null, '/apps/logcheck/api/status');
		$res = $mw->afterException($api, 'getStatus', new ForbiddenException('Not authorized.'));
		self::assertInstanceOf(JSONResponse::class, $res);
		self::assertSame(403, $res->getStatus());
		self::assertSame('LCK_FORBIDDEN', $res->getData()['error']);
	}

	public function testAfterExceptionReturnsTemplateForPage(): void
	{
		$access = $this->createMock(AccessService::class);
		$page = $this->createMock(PageController::class);
		$mw = $this->middleware($access, null, '/apps/logcheck/home');
		$res = $mw->afterException($page, 'home', new ForbiddenException('Not authorized.'));
		self::assertInstanceOf(TemplateResponse::class, $res);
		// An authorization failure must not answer 200 — deny at HTTP level too.
		self::assertSame(403, $res->getStatus());
	}

	public function testAfterExceptionWrapsUnexpectedApiFailureInJsonEnvelope(): void
	{
		$access = $this->createMock(AccessService::class);
		$api = $this->createMock(ApiController::class);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');
		$mw = $this->middleware($access, null, '/apps/logcheck/api/status', $logger);
		$res = $mw->afterException($api, 'getStatus', new \RuntimeException('db gone'));
		self::assertInstanceOf(JSONResponse::class, $res);
		self::assertSame(500, $res->getStatus());
		self::assertSame('LCK_INTERNAL', $res->getData()['error']);
	}


	public function testApiForbiddenMessageUsesRequestLocaleCatalog(): void
	{
		$access = $this->createMock(AccessService::class);
		$api = $this->createMock(ApiController::class);
		$mw = $this->middleware($access, null, '/apps/logcheck/api/status', null, $this->germanCatalogL10n());
		$res = $mw->afterException($api, 'getStatus', new ForbiddenException('Not authorized.'));
		self::assertSame('Nicht autorisiert.', $res->getData()['message']);
	}

	public function testApiInternalErrorMessageUsesRequestLocaleCatalog(): void
	{
		$access = $this->createMock(AccessService::class);
		$api = $this->createMock(ApiController::class);
		$mw = $this->middleware($access, null, '/apps/logcheck/api/status', null, $this->germanCatalogL10n());
		$res = $mw->afterException($api, 'getStatus', new \RuntimeException('db gone'));
		self::assertSame('Unerwarteter Serverfehler.', $res->getData()['message']);
	}

	public function testAfterExceptionRethrowsUnexpectedPageFailure(): void
	{
		$access = $this->createMock(AccessService::class);
		$page = $this->createMock(PageController::class);
		$mw = $this->middleware($access, null, '/apps/logcheck/home');
		$this->expectException(\RuntimeException::class);
		$mw->afterException($page, 'home', new \RuntimeException('db gone'));
	}
}
