<?php

namespace Drupal\wire;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Security\TrustedCallbackInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Fills in the CSRF token of the "w-csrf-token" meta tag on each request.
 *
 * The page cache keeps only the placeholder, so each session gets its own
 * token for the current path.
 */
class CsrfTokenLazyBuilder implements TrustedCallbackInterface {

  public const PLACEHOLDER = 'wire-csrf-token-placeholder';

  public function __construct(
    protected CsrfTokenGenerator $csrfToken,
    protected RequestStack $requestStack,
  ) {}

  public static function trustedCallbacks(): array {
    return ['renderToken'];
  }

  public function renderToken(): array {
    $path = $this->requestStack->getCurrentRequest()->getPathInfo();

    return [
      '#markup' => $this->csrfToken->get($path),
      '#cache' => ['contexts' => ['session', 'url.path']],
    ];
  }

  /**
   * Returns the html_head item for the meta tag.
   */
  public static function metaTag(): array {
    return [
      [
        '#tag' => 'meta',
        '#attributes' => [
          'name' => 'w-csrf-token',
          'content' => self::PLACEHOLDER,
        ],
        '#attached' => [
          'placeholders' => [
            self::PLACEHOLDER => [
              '#lazy_builder' => ['wire.csrf_token_lazy_builder:renderToken', []],
            ],
          ],
        ],
      ],
      'wire-csrf-token',
    ];
  }

}
