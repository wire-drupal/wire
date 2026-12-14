<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Tests\wire\Fixtures\Component\NoCacheAttributeComponent;
use Drupal\wire\Request;
use Drupal\wire\Response;
use Drupal\wire\StackMiddleware\HydrationMiddleware\HashDataPropertiesForDirtyDetection;
use Drupal\wire\WireComponentBase;
use PHPUnit\Framework\Attributes\CoversClass;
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
