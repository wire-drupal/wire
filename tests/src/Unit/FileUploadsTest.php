<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Tests\wire\Traits\TemporaryUploadDirectoryTrait;
use Drupal\wire\FileUploadConfiguration;
use Drupal\wire\TemporaryUploadedFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Tests the cleanup of old uploads and the extension of stored files.
 */
#[CoversClass(FileUploadConfiguration::class)]
#[CoversClass(TemporaryUploadedFile::class)]
#[Group('wire')]
final class FileUploadsTest extends TestCase {

  use TemporaryUploadDirectoryTrait;

  private const NOW = 1_800_000_000;

  /**
   * The smallest valid PNG image: 1 x 1 pixel.
   */
  private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==';

  protected function setUp(): void {
    parent::setUp();
    $this->setUpTemporaryUploadDirectory();
  }

  protected function tearDown(): void {
    $this->tearDownTemporaryUploadDirectory();
    parent::tearDown();
  }

  public function testCleanupDeletesOnlyUploadsOlderThan24Hours(): void {
    \mkdir($this->uploadDirectory());
    $old = $this->uploadDirectory() . '/old.bin';
    $recent = $this->uploadDirectory() . '/recent.bin';
    \file_put_contents($old, 'old');
    \file_put_contents($recent, 'recent');
    \touch($old, self::NOW - 24 * 60 * 60 - 1);
    \touch($recent, self::NOW - 60);

    FileUploadConfiguration::cleanupOldUploads(self::NOW);

    $this->assertFileDoesNotExist($old);
    $this->assertFileExists($recent);
  }

  /**
   * Cron removes uploads that the user never finished.
   */
  public function testCronDeletesOldUploads(): void {
    require_once \dirname(__DIR__, 3) . '/wire.module';
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);
    \Drupal::getContainer()->set('datetime.time', $time);

    \mkdir($this->uploadDirectory());
    $old = $this->uploadDirectory() . '/old.bin';
    $recent = $this->uploadDirectory() . '/recent.bin';
    \file_put_contents($old, 'old');
    \file_put_contents($recent, 'recent');
    \touch($old, self::NOW - 24 * 60 * 60 - 1);
    \touch($recent, self::NOW - 60);

    \wire_cron();

    $this->assertFileDoesNotExist($old);
    $this->assertFileExists($recent);
  }

  public function testCleanupWithoutUploadDirectoryDoesNothing(): void {
    FileUploadConfiguration::cleanupOldUploads(self::NOW);

    $this->assertDirectoryDoesNotExist($this->uploadDirectory());
  }

  /**
   * The stored extension comes from the content, not from the client name.
   */
  #[DataProvider('storedExtensionProvider')]
  public function testStoredFileExtension(string $clientName, string $content, string $expected): void {
    $path = \tempnam($this->tempDirectory, 'upload');
    \file_put_contents($path, $content);
    $file = new UploadedFile($path, $clientName, NULL, \UPLOAD_ERR_OK, TRUE);

    $filename = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($file);

    $this->assertStringEndsWith('-.' . $expected, $filename);
  }

  public static function storedExtensionProvider(): array {
    $png = \base64_decode(self::PNG);
    return [
      'real PNG' => ['photo.png', $png, 'png'],
      'PNG with a wrong client name' => ['photo.txt', $png, 'png'],
      'HTML named as PNG' => ['photo.png', '<!DOCTYPE html><html><body><script></script></body></html>', 'bin'],
      'SVG' => ['image.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script></script></svg>', 'bin'],
      'PDF' => ['doc.pdf', "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n", 'bin'],
    ];
  }

}
