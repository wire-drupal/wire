<?php

namespace Drupal\wire\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountProxy;
use Drupal\wire\Exceptions\AccessDeniedException;
use Drupal\wire\Exceptions\BadRequestExceptionInterface;
use Drupal\wire\LifecycleManager;
use Drupal\wire\Wire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Class HttpConnectionHandler
 *
 * @package Drupal\wire\Controller
 */
class HttpConnectionHandler implements ContainerInjectionInterface {

  protected ?Request $currentRequest;

  public function __construct(
    protected RequestStack       $requestStack,
    protected AccountProxy       $account,
    protected CsrfTokenGenerator $csrfToken) {
  }

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('request_stack'),
      $container->get('current_user'),
      $container->get('csrf_token')
    );
  }

  public function handle(): JsonResponse {
    $this->currentRequest = $this->requestStack->getCurrentRequest();

    if (!$this->hasAndItIsValidCsrfToken()) {
      throw new AccessDeniedHttpException('Bad token');
    }

    $payload = Wire::getPayloadFromRequest($this->currentRequest);

    try {
      $response = LifecycleManager::fromSubsequentRequest($payload)
        ->boot()
        ->hydrate()
        ->renderToView()
        ->dehydrate()
        ->toSubsequentResponse();
    }
    catch (AccessDeniedException $e) {
      throw new AccessDeniedHttpException($e->getMessage());
    }
    catch (BadRequestExceptionInterface $e) {
      throw new BadRequestHttpException($e->getMessage(), $e);
    }

    return new JsonResponse($response);
  }

  private function hasAndItIsValidCsrfToken(): bool {

    // Only check for authenticated users.
    // @see: https://www.drupal.org/node/2319205
    if ($this->account->isAnonymous()) {
      return TRUE;
    }

    $csrfTokenInHeader = $this->currentRequest->headers->get('W-CSRF-TOKEN');
    if (empty($csrfTokenInHeader)) {
      return FALSE;
    }

    // The token is generated for the path of the page that sends the request.
    $referer = $this->currentRequest->headers->get('referer');
    if (empty($referer)) {
      return FALSE;
    }

    $request = new Request();
    $request = $request->create($referer);

    return $this->csrfToken->validate(
      $csrfTokenInHeader,
      $this->removeBasePath($request->getPathInfo())
    );

  }

  /**
   * Matches Request::getPathInfo(), which CsrfTokenLazyBuilder uses for the token.
   */
  private function removeBasePath(string $path): string {
    $basePath = $this->currentRequest->getBasePath();
    if ($basePath === '') {
      return $path;
    }
    if ($path === $basePath) {
      return '/';
    }
    if (\str_starts_with($path, $basePath . '/')) {
      return \substr($path, \strlen($basePath));
    }
    return $path;
  }

}
