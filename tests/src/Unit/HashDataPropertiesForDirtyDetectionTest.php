<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\wire\Fixtures\Component\NoCacheAttributeComponent;
use Drupal\wire\Request;
use Drupal\wire\Response;
use Drupal\wire\StackMiddleware\HydrationMiddleware\HashDataPropertiesForDirtyDetection;
use Drupal\wire\StackMiddleware\HydrationMiddleware\HydratePublicProperties;
use Drupal\wire\WireComponentBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests "effects.dirty", which tells the browser to refresh bound inputs.
 */
#[CoversClass(HashDataPropertiesForDirtyDetection::class)]
#[Group('wire')]
final class HashDataPropertiesForDirtyDetectionTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    (new \ReflectionProperty(HashDataPropertiesForDirtyDetection::class, 'propertyHashesByComponentId'))->setValue(NULL, []);
    \Drupal::setContainer(new ContainerBuilder());
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testPropertyChangedByServerIsDirty(): void {
    $component = $this->createComponent('instance-a');
    $request = $this->createRequest('instance-a', ['name' => 'wire', 'count' => 1]);

    HashDataPropertiesForDirtyDetection::hydrate($component, $request);
    $response = $this->createResponse($request, ['name' => 'WIRE', 'count' => 1]);
    HashDataPropertiesForDirtyDetection::dehydrate($component, $response);

    $this->assertSame(['name'], $response->effects['dirty']);
  }

  /**
   * A value set by the browser (rehashProperty) is not dirty.
   */
  public function testPropertyUpdatedByBrowserIsNotDirty(): void {
    $component = $this->createComponent('instance-a');
    $request = $this->createRequest('instance-a', ['name' => '']);

    HashDataPropertiesForDirtyDetection::hydrate($component, $request);
    HashDataPropertiesForDirtyDetection::rehashProperty('name', 'wire', $component);
    $response = $this->createResponse($request, ['name' => 'wire']);
    HashDataPropertiesForDirtyDetection::dehydrate($component, $response);

    $this->assertSame([], $response->effects['dirty']);
  }

  /**
   * Two instances of one component on a page do not share hashes.
   */
  public function testInstancesOfOneComponentAreTrackedSeparately(): void {
    $first = $this->createComponent('instance-a');
    $second = $this->createComponent('instance-b');
    $firstRequest = $this->createRequest('instance-a', ['name' => 'first']);
    $secondRequest = $this->createRequest('instance-b', ['name' => 'second']);

    HashDataPropertiesForDirtyDetection::hydrate($first, $firstRequest);
    HashDataPropertiesForDirtyDetection::hydrate($second, $secondRequest);
    $firstResponse = $this->createResponse($firstRequest, ['name' => 'first']);
    HashDataPropertiesForDirtyDetection::dehydrate($first, $firstResponse);

    $this->assertSame([], $firstResponse->effects['dirty']);
  }

  /**
   * A typed property converts the typed value. That is not a server change.
   *
   * If the property is dirty, the browser overwrites the focused input.
   */
  #[DataProvider('typedInputProvider')]
  public function testTypedInputIsNotDirty(string $property, string $typed, mixed $stored): void {
    $component = new DirtyDetectionTestComponent(['uniqueId' => 'instance-a'], 'dirty', []);

    $response = $this->syncAndDehydrate($component, $property, $typed);

    $this->assertSame($stored, \data_get($component, $property));
    $this->assertSame([], $response->effects['dirty']);
  }

  public static function typedInputProvider(): array {
    return [
      'float with a trailing dot' => ['price', '1.', 1.0],
      'float with a trailing zero' => ['price', '0.50', 0.5],
      'float in exponent form' => ['price', '1e2', 100.0],
      'int with leading zeros' => ['qty', '007', 7],
      'string stays a string' => ['note', '1.', '1.'],
      'nested array value' => ['form.price', '0.50', '0.50'],
    ];
  }

  /**
   * A change made in an updated hook is a server change.
   */
  public function testValueChangedInUpdatedHookIsDirty(): void {
    $component = new DirtyDetectionTestComponent(['uniqueId' => 'instance-a'], 'dirty', []);

    $response = $this->syncAndDehydrate($component, 'doubled', '1.5');

    $this->assertSame(3.0, $component->doubled);
    $this->assertSame(['doubled'], $response->effects['dirty']);
  }

  private function syncAndDehydrate(WireComponentBase $component, string $property, string $typed): Response {
    $request = $this->createRequest('instance-a', [
      'price' => 0,
      'qty' => 0,
      'note' => '',
      'doubled' => 0,
      'form' => ['price' => 0],
    ]);
    HashDataPropertiesForDirtyDetection::hydrate($component, $request);

    $component->callMethod('$sync', [$property, $typed]);

    $response = Response::fromRequest($request);
    HydratePublicProperties::dehydrate($component, $response);
    HashDataPropertiesForDirtyDetection::dehydrate($component, $response);

    return $response;
  }

  private function createComponent(string $instanceId): WireComponentBase {
    return new NoCacheAttributeComponent(['uniqueId' => $instanceId], 'example_form', []);
  }

  private function createRequest(string $instanceId, array $data): Request {
    return new Request([
      'fingerprint' => ['id' => $instanceId, 'name' => 'example_form'],
      'updates' => [],
      'serverMemo' => ['data' => $data],
    ]);
  }

  private function createResponse(Request $request, array $data): Response {
    $response = Response::fromRequest($request);
    $response->memo['data'] = $data;
    return $response;
  }

}

/**
 * A component with typed properties.
 */
final class DirtyDetectionTestComponent extends WireComponentBase {

  public float $price = 0;

  public int $qty = 0;

  public string $note = '';

  public float $doubled = 0;

  public array $form = ['price' => 0];

  public function updatedDoubled($value): void {
    $this->doubled = (float) $value * 2;
  }

}
