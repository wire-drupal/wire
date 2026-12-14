<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\wire\Fixtures\Component\TypedPropertiesComponent;
use Drupal\wire\Exceptions\BadRequestExceptionInterface;
use Drupal\wire\Exceptions\InvalidPropertyValueException;
use Drupal\wire\Exceptions\MethodNotFoundException;
use Drupal\wire\Exceptions\NonPublicComponentMethodCall;
use Drupal\wire\Exceptions\PublicPropertyNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that bad data from the browser throws a bad-request exception.
 */
#[CoversClass(InvalidPropertyValueException::class)]
#[Group('wire')]
final class BadRequestExceptionTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    \Drupal::setContainer(new ContainerBuilder());
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  #[DataProvider('badCallProvider')]
  public function testBadCallThrowsBadRequestException(string $method, array $params, string $exception): void {
    $component = new TypedPropertiesComponent(['uniqueId' => 'test-id'], 'typed_properties', []);

    try {
      $component->callMethod($method, $params);
      $this->fail('No exception was thrown.');
    }
    catch (BadRequestExceptionInterface $e) {
      $this->assertInstanceOf($exception, $e);
    }
  }

  public static function badCallProvider(): array {
    return [
      'string into an int property' => ['$set', ['count', 'abc'], InvalidPropertyValueException::class],
      'dotted name on an int property' => ['$set', ['count.x', 1], InvalidPropertyValueException::class],
      'sync into an unknown property' => ['$sync', ['missing', 1], PublicPropertyNotFoundException::class],
      'toggle an unknown property' => ['$toggle', ['missing'], PublicPropertyNotFoundException::class],
      'toggle a protected property' => ['$toggle', ['secret'], PublicPropertyNotFoundException::class],
      'unknown method' => ['missing', [], MethodNotFoundException::class],
      'protected method' => ['hidden', [], NonPublicComponentMethodCall::class],
    ];
  }

  public function testGoodCallsStillWork(): void {
    $component = new TypedPropertiesComponent(['uniqueId' => 'test-id'], 'typed_properties', []);

    $component->callMethod('$set', ['count', 5]);
    $component->callMethod('$toggle', ['open']);
    $component->callMethod('increment');

    $this->assertSame(6, $component->count);
    $this->assertTrue($component->open);
  }

}
