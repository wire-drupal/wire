<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\wire\Traits\TemporaryUploadDirectoryTrait;
use Drupal\wire\Controller\FileUploadHandler;
use Drupal\wire\FileUploadSignature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Tests the rate limit, signature check and validation of the upload endpoint.
 */
#[CoversClass(FileUploadHandler::class)]
#[CoversClass(FileUploadSignature::class)]
#[Group('wire')]
final class FileUploadHandlerTest extends TestCase {

  use TemporaryUploadDirectoryTrait;

  private const NOW = 1_800_000_000;

  private const USER_ID = 7;

  protected function setUp(): void {
    parent::setUp();
    $this->setUpTemporaryUploadDirectory();
  }

  protected function tearDown(): void {
    $this->tearDownTemporaryUploadDirectory();
    parent::tearDown();
  }

  /**
   * An upload URL without a valid signature is denied (403).
   */
  #[DataProvider('invalidSignatureProvider')]
  public function testInvalidSignatureIsAccessDenied(array $query): void {
    $handler = $this->createHandler($query, [$this->createUploadedFile('photo.jpg')]);

    $this->expectException(AccessDeniedHttpException::class);
    $handler->handle();
  }

  public static function invalidSignatureProvider(): array {
    return [
      'no signature' => [[]],
      'wrong signature' => [['expires' => self::NOW + 60, 'signature' => 'wrong']],
      // The HMAC key is prefixed. The raw hash salt is the key of other checks.
      'signed with the raw hash salt' => [[
        'expires' => self::NOW + 300,
        'signature' => \hash_hmac('sha256', \json_encode([FileUploadSignature::uploadSubject(self::USER_ID), self::NOW + 300]), 'test-hash-salt'),
      ]],
    ];
  }

  /**
   * A correctly signed URL is denied (403) after it expires.
   */
  public function testExpiredSignatureIsAccessDenied(): void {
    $handler = $this->createHandler($this->signedQuery(self::NOW - 1), [$this->createUploadedFile('photo.jpg')]);

    $this->expectException(AccessDeniedHttpException::class);
    $handler->handle();
  }

  /**
   * A URL signed for one user is denied (403) for another user.
   */
  public function testSignatureOfAnotherUserIsAccessDenied(): void {
    $query = $this->signedQuery(self::NOW + 300, self::USER_ID + 1);
    $handler = $this->createHandler($query, [$this->createUploadedFile('photo.jpg')]);

    $this->expectException(AccessDeniedHttpException::class);
    $handler->handle();
  }

  /**
   * When the flood limit is reached, the request is denied (429).
   */
  public function testTooManyRequestsAreRejected(): void {
    $this->setUploadSettings(['max_uploads_per_minute' => 3]);
    $flood = $this->createMock(FloodInterface::class);
    $flood->expects($this->once())->method('isAllowed')
      ->with('wire.file_upload', 3, 60)
      ->willReturn(FALSE);
    $flood->expects($this->never())->method('register');
    $handler = $this->createHandler($this->signedQuery(), [$this->createUploadedFile('photo.jpg')], $flood);

    $this->expectException(TooManyRequestsHttpException::class);
    $handler->handle();
  }

  /**
   * A signed upload is stored. By default every extension is allowed.
   */
  public function testValidUploadIsStored(): void {
    $flood = $this->createMock(FloodInterface::class);
    $flood->method('isAllowed')->willReturn(TRUE);
    $flood->expects($this->once())->method('register')->with('wire.file_upload', 60);
    $handler = $this->createHandler($this->signedQuery(), [$this->createUploadedFile('archive.zip')], $flood);

    $response = $handler->handle();

    $this->assertSame(200, $response->getStatusCode());
    $paths = $this->decode($response)['paths'];
    $this->assertCount(1, $paths);
    $this->assertFileExists($this->uploadDirectory() . '/' . $paths[0]);
  }

  public function testTooLargeFileIsRejected(): void {
    $this->setUploadSettings(['max_file_size' => 5]);
    $handler = $this->createHandler($this->signedQuery(), [$this->createUploadedFile('photo.jpg', '0123456789')]);

    $response = $handler->handle();

    $this->assertSame(422, $response->getStatusCode());
    $this->assertArrayHasKey('files.0', $this->decode($response)['errors']);
    $this->assertDirectoryDoesNotExist($this->uploadDirectory());
  }

  /**
   * PHP drops all files when the body is larger than post_max_size (422).
   */
  public function testRequestWithoutFilesIsRejected(): void {
    $handler = $this->createHandler($this->signedQuery(), []);

    $response = $handler->handle();

    $this->assertSame(422, $response->getStatusCode());
    $this->assertSame(['files.0' => 'The files.0 failed to upload.'], $this->decode($response)['errors']);
  }

  public function testTooManyFilesAreRejected(): void {
    $this->setUploadSettings(['max_files' => 1]);
    $handler = $this->createHandler($this->signedQuery(), [
      $this->createUploadedFile('a.jpg'),
      $this->createUploadedFile('b.jpg'),
    ]);

    $response = $handler->handle();

    $this->assertSame(422, $response->getStatusCode());
    $this->assertArrayHasKey('files', $this->decode($response)['errors']);
  }

  public function testBlockedExtensionIsRejected(): void {
    $this->setUploadSettings(['allowed_extensions' => ['PNG']]);
    $handler = $this->createHandler($this->signedQuery(), [
      $this->createUploadedFile('ok.png'),
      $this->createUploadedFile('blocked.jpg'),
    ]);

    $response = $handler->handle();

    $this->assertSame(422, $response->getStatusCode());
    $this->assertSame(['files.1'], \array_keys($this->decode($response)['errors']));
  }

  private function signedQuery(int $expires = self::NOW + 300, int $userId = self::USER_ID): array {
    return [
      'expires' => $expires,
      'signature' => (new FileUploadSignature())->generate(FileUploadSignature::uploadSubject($userId), $expires),
    ];
  }

  private function createHandler(array $query, array $files, ?FloodInterface $flood = NULL): FileUploadHandler {
    $request = Request::create(
      '/wire/upload-file?' . \http_build_query($query),
      'POST',
      [],
      [],
      ['files' => $files]
    );
    $requestStack = new RequestStack();
    $requestStack->push($request);

    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);

    $account = $this->createMock(AccountInterface::class);
    $account->method('id')->willReturn(self::USER_ID);

    if (!$flood) {
      $flood = $this->createMock(FloodInterface::class);
      $flood->method('isAllowed')->willReturn(TRUE);
    }

    return new FileUploadHandler($requestStack, $time, $account, $flood);
  }

  private function createUploadedFile(string $name, string $content = 'content'): UploadedFile {
    $path = \tempnam($this->tempDirectory, 'upload');
    \file_put_contents($path, $content);

    return new UploadedFile($path, $name, NULL, \UPLOAD_ERR_OK, TRUE);
  }

  private function decode(JsonResponse $response): array {
    return \json_decode((string) $response->getContent(), TRUE);
  }

}
