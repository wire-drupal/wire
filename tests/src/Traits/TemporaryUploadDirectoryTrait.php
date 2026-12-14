<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Traits;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Site\Settings;

/**
 * Gives a unit test its own Drupal temp directory and Wire upload settings.
 *
 * Call setUpTemporaryUploadDirectory() in setUp() and
 * tearDownTemporaryUploadDirectory() in tearDown().
 */
trait TemporaryUploadDirectoryTrait {

  private string $tempDirectory;

  private function setUpTemporaryUploadDirectory(): void {
    $this->tempDirectory = \sys_get_temp_dir() . '/wire-test-' . \bin2hex(\random_bytes(6));
    \mkdir($this->tempDirectory);

    $fileSystem = $this->createMock(FileSystemInterface::class);
    $fileSystem->method('getTempDirectory')->willReturn($this->tempDirectory);
    $container = new ContainerBuilder();
    $container->set('file_system', $fileSystem);
    \Drupal::setContainer($container);

    $this->setUploadSettings([]);
  }

  private function tearDownTemporaryUploadDirectory(): void {
    \Drupal::unsetContainer();
    $this->removeDirectory($this->tempDirectory);
  }

  /**
   * Sets $settings['wire_file_upload'] for the test.
   */
  private function setUploadSettings(array $upload): void {
    new Settings([
      'hash_salt' => 'test-hash-salt',
      'wire_file_upload' => $upload,
    ]);
  }

  /**
   * The "wire-file" directory inside the test temp directory.
   */
  private function uploadDirectory(): string {
    return $this->tempDirectory . '/wire-file';
  }

  private function removeDirectory(string $directory): void {
    if (!\is_dir($directory)) {
      return;
    }
    foreach (\scandir($directory) as $item) {
      if ($item === '.' || $item === '..') {
        continue;
      }
      $path = $directory . '/' . $item;
      \is_dir($path) ? $this->removeDirectory($path) : \unlink($path);
    }
    \rmdir($directory);
  }

}
