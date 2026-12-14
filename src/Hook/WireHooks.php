<?php

declare(strict_types=1);

namespace Drupal\wire\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\wire\CsrfTokenLazyBuilder;
use Drupal\wire\FileUploadConfiguration;

/**
 * Hook implementations for Wire.
 */
final class WireHooks {

  public function __construct(
    private readonly AccountInterface $currentUser,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$page): void {
    if (!$this->currentUser->isAnonymous()) {
      $page['#attached']['html_head'][] = CsrfTokenLazyBuilder::metaTag();
    }
  }

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    FileUploadConfiguration::cleanupOldUploads($this->time->getCurrentTime());
  }

}
