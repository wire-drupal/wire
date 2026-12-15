<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Tests\wire\Traits\TemporaryUploadDirectoryTrait;
use Drupal\wire\Controller\FilePreviewHandler;
use Drupal\wire\FileUploadSignature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\MimeTypeGuesserInterface;

/**
 * Tests the signature and file type checks of the preview endpoint.
 */
#[CoversClass(FilePreviewHandler::class)]
#[Group('wire')]
final class FilePreviewHandlerTest extends TestCase {

  use TemporaryUploadDirectoryTrait;

  private const NOW = 1_800_000_000;

  protected function setUp(): void {
    parent::setUp();
    $this->setUpTemporaryUploadDirectory();
    \mkdir($this->uploadDirectory());
  }

  protected function tearDown(): void {
    $this->tearDownTemporaryUploadDirectory();
    parent::tearDown();
  }

  public function testSignedPreviewIsServed(): void {
    $filename = $this->createStoredFile('abc-metaeC5wbmc=-.png');

    $response = $this->createHandler($this->signedQuery($filename))->handle($filename);

    $this->assertSame(200, $response->getStatusCode());
    $this->assertStringStartsWith('image/png', $response->headers->get('Content-Type'));
  }

  /**
   * A shared cache must not keep a private upload longer than its signed URL.
   */
  public function testSignedPreviewIsPrivateAndCachedForPreviewTime(): void {
    $filename = $this->createStoredFile('abc-metaeC5wbmc=-.png');

    $response = $this->createHandler($this->signedQuery($filename))->handle($filename);

    $this->assertTrue($response->headers->hasCacheControlDirective('private'));
    $this->assertFalse($response->headers->hasCacheControlDirective('public'));
    $this->assertSame('1800', $response->headers->getCacheControlDirective('max-age'));
    $this->assertSame(self::NOW + 1800, $response->getExpires()->getTimestamp());
  }

  public function testUnsignedPreviewIsAccessDenied(): void {
    $filename = $this->createStoredFile('abc-metaeC5wbmc=-.png');

    $this->expectException(AccessDeniedHttpException::class);
    $this->createHandler([])->handle($filename);
  }

  /**
   * A signature for one file does not work for another file.
   */
  public function testSignatureOfAnotherFileIsAccessDenied(): void {
    $filename = $this->createStoredFile('abc-metaeC5wbmc=-.png');
    $query = $this->signedQuery('other-metaeC5wbmc=-.png');

    $this->expectException(AccessDeniedHttpException::class);
    $this->createHandler($query)->handle($filename);
  }

  /**
   * The HMAC key is prefixed. The raw hash salt is the key of other checks.
   */
  public function testSignatureWithRawHashSaltIsAccessDenied(): void {
    $filename = $this->createStoredFile('abc-metaeC5wbmc=-.png');
    $expires = self::NOW + 300;
    $query = [
      'expires' => $expires,
      'signature' => \hash_hmac('sha256', \json_encode([FileUploadSignature::previewSubject($filename), $expires]), 'test-hash-salt'),
    ];

    $this->expectException(AccessDeniedHttpException::class);
    $this->createHandler($query)->handle($filename);
  }

  public function testExpiredPreviewIsAccessDenied(): void {
    $filename = $this->createStoredFile('abc-metaeC5wbmc=-.png');

    $this->expectException(AccessDeniedHttpException::class);
    $this->createHandler($this->signedQuery($filename, self::NOW - 1))->handle($filename);
  }

  /**
   * Files that are not previewable, like ".bin" or ".svg", are never served.
   */
  public function testNotPreviewableFileIsAccessDenied(): void {
    $filename = $this->createStoredFile('abc-metaeC5zdmc=-.svg');

    $this->expectException(AccessDeniedHttpException::class);
    $this->createHandler($this->signedQuery($filename))->handle($filename);
  }

  public function testMissingFileIsNotFound(): void {
    $filename = 'missing-metaeC5wbmc=-.png';

    $this->expectException(NotFoundHttpException::class);
    $this->createHandler($this->signedQuery($filename))->handle($filename);
  }

  private function signedQuery(string $filename, int $expires = self::NOW + 300): array {
    return [
      'expires' => $expires,
      'signature' => (new FileUploadSignature())->generate(FileUploadSignature::previewSubject($filename), $expires),
    ];
  }

  private function createStoredFile(string $filename): string {
    \file_put_contents($this->uploadDirectory() . '/' . $filename, 'content');
    return $filename;
  }

  private function createHandler(array $query): FilePreviewHandler {
    $requestStack = new RequestStack();
    $requestStack->push(Request::create('/wire/preview-file/x?' . \http_build_query($query)));

    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);

    $mimeTypeGuesser = $this->createMock(MimeTypeGuesserInterface::class);
    $mimeTypeGuesser->method('guessMimeType')->willReturn('image/png');

    return new FilePreviewHandler($mimeTypeGuesser, $requestStack, $time);
  }

}
