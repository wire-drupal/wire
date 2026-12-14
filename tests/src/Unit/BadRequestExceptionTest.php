<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\wire\Fixtures\Component\TypedPropertiesComponent;
use Drupal\wire\Exceptions\BadRequestExceptionInterface;
use Drupal\wire\Exceptions\InvalidMethodArgumentsException;
use Drupal\wire\Exceptions\InvalidPropertyValueException;
use Drupal\wire\Exceptions\MethodNotFoundException;
use Drupal\wire\Exceptions\NonPublicComponentMethodCall;
use Drupal\wire\Exceptions\PublicPropertyNotFoundException;
use Drupal\wire\Exceptions\ReadonlyPropertyException;
use Drupal\wire\WireComponentBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that bad data from the browser throws a bad-request exception.
 */
#[CoversClass(InvalidPropertyValueException::class)]
#[CoversClass(InvalidMethodArgumentsException::class)]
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

  #[DataProvider('badArgumentsProvider')]
  public function testBadArgumentsThrowBadRequestException(string $method, array $params): void {
    $component = self::argumentsComponent();

    try {
      $component->callMethod($method, $params);
      $this->fail('No exception was thrown.');
    }
    catch (InvalidMethodArgumentsException $e) {
      $this->assertInstanceOf(\TypeError::class, $e->getPrevious());
      $this->assertSame([], $component->calls);
    }
  }

  public static function badArgumentsProvider(): array {
    return [
      'string into an int argument' => ['add', ['abc']],
      'array into an int argument' => ['add', [[1]]],
      'missing argument' => ['add', []],
      'NULL into a non-nullable argument' => ['add', [NULL]],
      'array into a union type' => ['addUnion', [[1]]],
      'string into a class type' => ['addDate', ['2026-01-01']],
      'bad variadic argument' => ['addMany', [1, 'abc']],
      'NULL into the updating hook' => ['$set', ['name', NULL]],
      'array into the updated hook' => ['$set', ['title', ['x']]],
      'NULL into the generic updated hook' => ['$set', ['label', NULL]],
    ];
  }

  #[DataProvider('readonlyProvider')]
  public function testWritingReadonlyPropertyThrowsBadRequestException(string $method, array $params): void {
    $component = self::argumentsComponent();

    try {
      $component->callMethod($method, $params);
      $this->fail('No exception was thrown.');
    }
    catch (ReadonlyPropertyException $e) {
      $this->assertInstanceOf(BadRequestExceptionInterface::class, $e);
      $this->assertSame('fixed', $component->fixed);
      $this->assertSame([], $component->calls);
    }
  }

  public static function readonlyProvider(): array {
    return [
      'sync' => ['$sync', ['fixed', 'x']],
      'set' => ['$set', ['fixed', 'x']],
      'toggle' => ['$toggle', ['fixed']],
      'dotted name' => ['$set', ['fixedList.0', 'x']],
    ];
  }

  #[DataProvider('goodArgumentsProvider')]
  public function testGoodArgumentsStillWork(string $method, array $params, array $calls): void {
    $component = self::argumentsComponent();

    $component->callMethod($method, $params);

    $this->assertSame($calls, $component->calls);
  }

  public static function goodArgumentsProvider(): array {
    return [
      'numeric string into an int argument' => ['add', ['5'], ['add:5']],
      'extra argument' => ['add', [5, 6], ['add:5']],
      'NULL into a nullable argument' => ['addNullable', [NULL], ['addNullable:']],
      'optional argument left out' => ['addNullable', [], ['addNullable:7']],
      'string into a union type' => ['addUnion', ['x'], ['addUnion:x']],
      'variadic arguments' => ['addMany', [1, '2'], ['addMany:3']],
      'string into the hooks' => ['$set', ['name', 'x'], ['updatingName:x', 'updatedName:x']],
    ];
  }

  /**
   * A TypeError from inside the method body is a server bug, so it stays.
   */
  #[DataProvider('bodyErrorProvider')]
  public function testTypeErrorInMethodBodyIsNotBadRequest(string $method, array $params): void {
    $component = self::argumentsComponent();

    try {
      $component->callMethod($method, $params);
      $this->fail('No exception was thrown.');
    }
    catch (BadRequestExceptionInterface $e) {
      $this->fail('A TypeError from the method body became a bad request.');
    }
    catch (\TypeError $e) {
      $this->assertNotInstanceOf(BadRequestExceptionInterface::class, $e);
    }
  }

  public static function bodyErrorProvider(): array {
    return [
      'internal function in the body' => ['callsInternal', [1]],
      'own method with bad argument in the body' => ['callsAddBadly', [1]],
      'own method without argument in the body' => ['callsAddWithout', [1]],
      'wrong return type' => ['returnsWrongType', [1]],
      'TypeError in the updated hook body' => ['$set', ['broken', 'x']],
    ];
  }

  private static function argumentsComponent(): WireComponentBase {
    return new class(['uniqueId' => 'test-id'], 'arguments', []) extends WireComponentBase {

      public array $calls = [];

      public ?string $name = NULL;

      public mixed $title = '';

      public ?string $label = NULL;

      public string $broken = '';

      public readonly string $fixed;

      public readonly array $fixedList;

      public function __construct(array $configuration, $plugin_id, $plugin_definition) {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
        $this->fixed = 'fixed';
        $this->fixedList = ['a'];
      }

      public function add(int $n): void {
        $this->calls[] = 'add:' . $n;
      }

      public function addNullable(?int $n = 7): void {
        $this->calls[] = 'addNullable:' . $n;
      }

      public function addUnion(int|string $n): void {
        $this->calls[] = 'addUnion:' . $n;
      }

      public function addDate(\DateTimeInterface $date): void {
        $this->calls[] = 'addDate';
      }

      public function addMany(int ...$n): void {
        $this->calls[] = 'addMany:' . \array_sum($n);
      }

      public function callsInternal(int $n): void {
        \array_sum('not an array');
      }

      public function callsAddBadly(int $n): void {
        $this->add('abc');
      }

      public function callsAddWithout(int $n): void {
        $this->add();
      }

      public function returnsWrongType(int $n): int {
        return 'abc';
      }

      public function updating(string $name, mixed $value): void {}

      public function updated(string $name, int|string|array $value): void {}

      public function updatingName(string $value): void {
        $this->calls[] = 'updatingName:' . $value;
      }

      public function updatedName(string $value): void {
        $this->calls[] = 'updatedName:' . $value;
      }

      public function updatedTitle(string $value): void {}

      public function updatingFixed(): void {
        $this->calls[] = 'updatingFixed';
      }

      public function updatedBroken(string $value): void {
        \array_sum($value);
      }

    };
  }

}
