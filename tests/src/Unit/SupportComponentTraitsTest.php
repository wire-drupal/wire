<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\wire\Features\SupportComponentTraits;
use Drupal\wire\Wire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that trait lifecycle hooks run with their arguments.
 */
#[CoversClass(SupportComponentTraits::class)]
#[Group('wire')]
final class SupportComponentTraitsTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    \Drupal::setContainer(new ContainerBuilder());
    SupportComponentTraits::init();
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testHooksRunWithTheirArguments(): void {
    $component = new SupportComponentTraitsTestComponent();
    $request = new \stdClass();
    $view = new \stdClass();

    Wire::dispatch('component.boot', $component);
    Wire::dispatch('component.hydrate', $component);
    Wire::dispatch('component.mount', $component, ['a' => 1, 'b' => 2]);
    Wire::dispatch('component.booted', $component, $request);
    Wire::dispatch('component.updating', $component, 'name', 'new');
    Wire::dispatch('component.updated', $component, 'name', 'new');
    Wire::dispatch('component.rendering', $component);
    Wire::dispatch('component.rendered', $component, $view);
    Wire::dispatch('component.dehydrate', $component);

    $this->assertSame([
      ['boot'],
      ['hydrate'],
      ['mount', 1, 2],
      ['booted', $request],
      ['updating', 'name', 'new'],
      ['updated', 'name', 'new'],
      ['rendering'],
      ['rendered', $view],
      ['dehydrate'],
    ], $component->calls);
  }

  public function testTraitMountGetsArgumentsByPosition(): void {
    $component = new SupportComponentTraitsTestComponent();

    Wire::dispatch('component.boot', $component);
    Wire::dispatch('component.mount', $component, ['b' => 'second', 'a' => 'first']);

    // Same as LifecycleManager::mount() for the main mount(): order wins, keys
    // are ignored.
    $this->assertSame([['boot'], ['mount', 'second', 'first']], $component->calls);
  }

}

/**
 * Records every trait hook call.
 */
trait RecordsHooks {

  public array $calls = [];

  public function bootRecordsHooks(): void {
    $this->calls[] = ['boot'];
  }

  public function hydrateRecordsHooks(): void {
    $this->calls[] = ['hydrate'];
  }

  public function mountRecordsHooks(...$params): void {
    $this->calls[] = ['mount', ...$params];
  }

  public function bootedRecordsHooks($request): void {
    $this->calls[] = ['booted', $request];
  }

  public function updatingRecordsHooks($name, $value): void {
    $this->calls[] = ['updating', $name, $value];
  }

  public function updatedRecordsHooks($name, $value): void {
    $this->calls[] = ['updated', $name, $value];
  }

  public function renderingRecordsHooks(): void {
    $this->calls[] = ['rendering'];
  }

  public function renderedRecordsHooks($view): void {
    $this->calls[] = ['rendered', $view];
  }

  public function dehydrateRecordsHooks(): void {
    $this->calls[] = ['dehydrate'];
  }

}

/**
 * A component stand-in that uses the recording trait.
 */
final class SupportComponentTraitsTestComponent {

  use RecordsHooks;

  public string $id = 'test-id';

  public function initializeTraits(): void {}

}
