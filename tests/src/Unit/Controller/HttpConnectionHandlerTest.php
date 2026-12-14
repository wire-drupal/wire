<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Session\AccountProxy;
use Drupal\wire\Controller\HttpConnectionHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Tests the CSRF check of the Wire message endpoint.
 */
#[CoversClass(HttpConnectionHandler::class)]
#[Group('wire')]
final class HttpConnectionHandlerTest extends TestCase {

  /**
   * A logged-in request without "Referer" is denied (403), not a 500.
   */
  public function testMissingRefererIsAccessDenied(): void {
    $csrfToken = $this->createMock(CsrfTokenGenerator::class);
    $csrfToken->expects($this->never())->method('validate');

    $handler = $this->createHandler($this->createMessageRequest(), $csrfToken);

    $this->expectException(AccessDeniedHttpException::class);
    $handler->handle();
  }

  /**
   * The token is validated against the path of the "Referer".
   */
  public function testTokenIsValidatedAgainstRefererPath(): void {
    $request = $this->createMessageRequest();
    $request->headers->set('Referer', 'https://example.com/node/1?page=2');

    $csrfToken = $this->createMock(CsrfTokenGenerator::class);
    $csrfToken->expects($this->once())
      ->method('validate')
      ->with('token', '/node/1')
      ->willReturn(TRUE);

    $handler = $this->createHandler($request, $csrfToken);

    // handle() continues into the Wire lifecycle, which needs the container.
    // Call the CSRF check alone.
    $this->setProtectedProperty($handler, 'currentRequest', $request);
    $this->assertTrue($this->callPrivateMethod($handler, 'hasAndItIsValidCsrfToken'));
  }

  private function createMessageRequest(): Request {
    $request = Request::create('/wire/message/counter', 'POST');
    $request->headers->set('W-CSRF-TOKEN', 'token');
    return $request;
  }

  private function createHandler(Request $request, CsrfTokenGenerator $csrfToken): HttpConnectionHandler {
    $requestStack = new RequestStack();
    $requestStack->push($request);

    $account = $this->createMock(AccountProxy::class);
    $account->method('isAnonymous')->willReturn(FALSE);

    return new HttpConnectionHandler($requestStack, $account, $csrfToken);
  }

  private function setProtectedProperty(object $object, string $name, mixed $value): void {
    (new \ReflectionProperty($object, $name))->setValue($object, $value);
  }

  private function callPrivateMethod(object $object, string $name): mixed {
    return (new \ReflectionMethod($object, $name))->invoke($object);
  }

}
