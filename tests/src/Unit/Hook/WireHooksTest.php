<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\wire\Traits\TemporaryUploadDirectoryTrait;
use Drupal\wire\CsrfTokenLazyBuilder;
use Drupal\wire\Hook\WireHooks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the Wire hook implementations.
 */
#[CoversClass(WireHooks::class)]
#[Group('wire')]
final class WireHooksTest extends TestCase {

  use TemporaryUploadDirectoryTrait;

  private const NOW = 1_800_000_000;

  protected function setUp(): void {
    parent::setUp();
    $this->setUpTemporaryUploadDirectory();
  }

  protected function tearDown(): void {
    $this->tearDownTemporaryUploadDirectory();
    parent::tearDown();
  }

  public function testAnonymousPageGetsNoMetaTag(): void {
    $page = ['#attached' => []];

    $this->hooks(anonymous: TRUE)->pageAttachments($page);

    $this->assertSame(['#attached' => []], $page);
  }

  public function testAuthenticatedPageGetsTheMetaTag(): void {
    $page = ['#attached' => []];

    $this->hooks(anonymous: FALSE)->pageAttachments($page);

    $this->assertSame([CsrfTokenLazyBuilder::metaTag()], $page['#attached']['html_head']);
  }

  /**
   * Cron removes uploads that the user never finished.
   */
  public function testCronDeletesOldUploads(): void {
    \mkdir($this->uploadDirectory());
    $old = $this->uploadDirectory() . '/old.bin';
    $recent = $this->uploadDirectory() . '/recent.bin';
    \file_put_contents($old, 'old');
    \file_put_contents($recent, 'recent');
    \touch($old, self::NOW - 24 * 60 * 60 - 1);
    \touch($recent, self::NOW - 60);

    $this->hooks(anonymous: TRUE)->cron();

    $this->assertFileDoesNotExist($old);
    $this->assertFileExists($recent);
  }

  private function hooks(bool $anonymous): WireHooks {
    $account = $this->createMock(AccountInterface::class);
    $account->method('isAnonymous')->willReturn($anonymous);
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);

    return new WireHooks($account, $time);
  }

}
