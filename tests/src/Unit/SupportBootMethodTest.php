<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\wire\Features\SupportBootMethod;
use Drupal\wire\Wire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a component's booted() gets the request itself.
 */
#[CoversClass(SupportBootMethod::class)]
#[Group('wire')]
final class SupportBootMethodTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    \Drupal::setContainer(new ContainerBuilder());
    SupportBootMethod::init();
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testBootedGetsTheRequest(): void {
    $component = new class {

      public mixed $received = NULL;

      public function booted($request): void {
        $this->received = $request;
      }

    };
    $request = new \stdClass();

    Wire::dispatch('component.booted', $component, $request);

    $this->assertSame($request, $component->received);
  }

}
