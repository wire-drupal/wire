<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Tests\wire\Traits\TemporaryUploadDirectoryTrait;
use Drupal\wire\ComponentConcerns\ReceivesEvents;
use Drupal\wire\ComponentConcerns\ValidatesInput;
use Drupal\wire\FileUploadConfiguration;
use Drupal\wire\TemporaryUploadedFile;
use Drupal\wire\WithFileUploads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Tests the cleanup of old uploads, stored extensions and upload errors.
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

  /**
   * A failed upload adds validation errors, not an exception.
   */
  #[DataProvider('uploadErroredProvider')]
  public function testUploadErroredAddsErrors(?string $errorsInJson, bool $isMultiple, array $expected): void {
    $component = new class {
      use ReceivesEvents;
      use ValidatesInput;
      use WithFileUploads;
    };

    $component->uploadErrored('photo', $errorsInJson, $isMultiple);

    $this->assertSame(['photo' => $expected], $component->getErrorBag()->toArray());
    $this->assertSame('upload:errored', $component->getEventQueue()[0]['event']);
  }

  /**
   * The server emits "upload:removed" only for a file that it removed.
   */
  #[DataProvider('removeUploadProvider')]
  public function testRemoveUploadEmitsOnlyForRemovedFile(bool $multiple, string $tmpFilename, array $expectedEvents, array $expectedNames): void {
    $files = [
      new TemporaryUploadedFile('a.png'),
      new TemporaryUploadedFile('b.png'),
    ];
    $component = new class {
      use ReceivesEvents;
      use WithFileUploads;

      public mixed $photos = NULL;

      public function getPropertyValue($name) {
        return $this->{$name};
      }

      public function syncInput($name, $value) {
        $this->{$name} = $value;
      }

    };
    $component->photos = $multiple ? $files : $files[0];

    $component->removeUpload('photos', $tmpFilename);

    $this->assertSame($expectedEvents, \array_column($component->getEventQueue(), 'params'));
    $remaining = $component->photos instanceof TemporaryUploadedFile ? [$component->photos] : (array) $component->photos;
    $this->assertSame($expectedNames, \array_map(fn ($file) => $file->getFilename(), $remaining));
  }

  public static function removeUploadProvider(): array {
    return [
      'array, file in the array' => [TRUE, 'b.png', [['photos', 'b.png']], ['a.png']],
      'array, file not in the array' => [TRUE, 'c.png', [], ['a.png', 'b.png']],
      'single, same file' => [FALSE, 'a.png', [['photos', 'a.png']], []],
      'single, other file' => [FALSE, 'c.png', [], ['a.png']],
    ];
  }

  public static function uploadErroredProvider(): array {
    return [
      'no errors from the server' => [NULL, FALSE, ['The photo failed to upload.']],
      'single file too large' => [
        \json_encode(['errors' => ['files.0' => 'The files.0 must not be greater than 100 kilobytes.']]),
        FALSE,
        ['The photo must not be greater than 100 kilobytes.'],
      ],
      'multiple files with errors' => [
        \json_encode(['errors' => [
          'files.0' => 'The files.0 must not be greater than 100 kilobytes.',
          'files.1' => 'The files.1 must be a file of type: jpg.',
        ]]),
        TRUE,
        [
          'The photo.0 must not be greater than 100 kilobytes.',
          'The photo.1 must be a file of type: jpg.',
        ],
      ],
    ];
  }

}
