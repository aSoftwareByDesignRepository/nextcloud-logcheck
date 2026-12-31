<?php

declare(strict_types=1);

namespace OCA\LogCheck\Middleware;

use OCA\LogCheck\AppInfo\Application;
use OCA\LogCheck\Controller\ApiController;
use OCA\LogCheck\Controller\PageController;
use OCA\LogCheck\Exception\ForbiddenException;
use OCA\LogCheck\Service\AccessService;
use OCA\LogCheck\Service\InstanceBrandService;
use OCA\LogCheck\Support\AssetRegistrar;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Middleware;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

final class EntitlementMiddleware extends Middleware
{
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly AccessService $accessService,
		private readonly IURLGenerator $urlGenerator,
		private readonly IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly ?InstanceBrandService $instanceBrand = null,
	) {
	}

	private function brandName(): string
	{
		return $this->instanceBrand?->name() ?? InstanceBrandService::FALLBACK_NAME;
	}

	public function beforeController($controller, string $methodName): void
	{
		if (!$controller instanceof PageController && !$controller instanceof ApiController) {
			return;
		}
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new ForbiddenException('Not authorized.');
		}
		$this->accessService->assertEntitled($user->getUID());
	}

	public function afterException($controller, string $methodName, \Exception $exception): Response
	{
		$isApi = $controller instanceof ApiController
			|| str_starts_with($this->request->getPathInfo() ?? '', '/apps/logcheck/api');
		if (!$exception instanceof ForbiddenException) {
			if ($isApi) {
				// API clients always get the JSON envelope — never a core HTML 500.
				$this->logger->error('HealthCheck API request failed unexpectedly', [
					'app' => Application::APP_ID,
					'exception' => $exception,
				]);
				return new JSONResponse(
					['error' => 'LCK_INTERNAL', 'message' => $this->l10n->t('Unexpected server error.')],
					Http::STATUS_INTERNAL_SERVER_ERROR,
				);
			}
			throw $exception;
		}
		if ($isApi) {
			return new JSONResponse(['error' => 'LCK_FORBIDDEN', 'message' => $this->l10n->t('Not authorized.')], Http::STATUS_FORBIDDEN);
		}
		// beforeController throws before PageController::registerAssets() runs —
		// without the shell styles the denied page renders completely unstyled.
		AssetRegistrar::registerStyles();
		$denied = new TemplateResponse('logcheck', 'access-denied', [
			'homeUrl' => $this->urlGenerator->linkToRoute('files.view.index'),
			'homeLabel' => $this->l10n->t('Back to %s', [$this->brandName()]),
			'instanceName' => $this->brandName(),
		], 'user');
		// An authorization failure must not answer 200 — deny at HTTP level too.
		$denied->setStatus(Http::STATUS_FORBIDDEN);
		return $denied;
	}
}
