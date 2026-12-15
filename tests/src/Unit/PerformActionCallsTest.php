<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\wire\Exceptions\DirectlyCallingLifecycleHooksNotAllowedException;
use Drupal\wire\Request;
use Drupal\wire\StackMiddleware\HydrationMiddleware\PerformActionCalls;
use Drupal\wire\WireComponentBase;
use Drupal\wire\WithPagination;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that the browser cannot call lifecycle hooks as actions.
 */
#[CoversClass(PerformActionCalls::class)]
#[Group('wire')]
final class PerformActionCallsTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    \Drupal::setContainer(new ContainerBuilder());
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  #[DataProvider('hookProvider')]
  public function testHookIsBlocked(string $method): void {
    $component = $this->component();

    try {
      PerformActionCalls::hydrate($component, $this->request($method));
      $this->fail('No exception was thrown.');
    }
    catch (DirectlyCallingLifecycleHooksNotAllowedException) {
      $this->assertSame([], $component->calls);
    }
  }

  public static function hookProvider(): array {
    $methods = [
      'mount',
      'boot',
      'booted',
      'rendering',
      'rendered',
      'hydrateTitle',
      'dehydrateTitle',
      'updatingTitle',
      'updatedTitle',
      'bootActionsTestTrait',
      'bootedActionsTestTrait',
      'mountActionsTestTrait',
      'renderingActionsTestTrait',
      'renderedActionsTestTrait',
      'initializeActionsTestTrait',
      'initializeWithPagination',
      'renderedWithPagination',
      // PHP method names are case-insensitive.
      'BOOT',
      'Booted',
      'MOUNTWithPagination',
      'bootactionstesttrait',
      // callMethod() trims the name.
      ' boot ',
    ];

    return \array_combine($methods, \array_map(fn($method) => [$method], $methods));
  }

  #[DataProvider('actionProvider')]
  public function testActionIsCalled(string $method): void {
    $component = $this->component();

    PerformActionCalls::hydrate($component, $this->request($method));

    $this->assertSame([$method], $component->calls);
  }

  public static function actionProvider(): array {
    $methods = ['mountainView', 'mountForm', 'bootstrapForm', 'bootedOnce', 'renderedList', 'initializeForm'];

    return \array_combine($methods, \array_map(fn($method) => [$method], $methods));
  }

  private function component(): PerformActionCallsTestComponent {
    return new PerformActionCallsTestComponent(['uniqueId' => 'test-id'], 'actions', []);
  }

  private function request(string $method): Request {
    return new Request([
      'fingerprint' => ['id' => 'test-id', 'name' => 'actions'],
      'updates' => [
        ['type' => 'callMethod', 'payload' => ['id' => 'x', 'method' => $method, 'params' => []]],
      ],
      'serverMemo' => ['data' => []],
    ]);
  }

}

/**
 * A trait with lifecycle hooks.
 */
trait ActionsTestTrait {

  public function bootActionsTestTrait(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function bootedActionsTestTrait(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function mountActionsTestTrait(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function renderingActionsTestTrait(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function renderedActionsTestTrait(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function initializeActionsTestTrait(): void {
    $this->calls[] = __FUNCTION__;
  }

}

/**
 * A component with lifecycle hooks and actions that look like hooks.
 */
final class PerformActionCallsTestComponent extends WireComponentBase {

  use ActionsTestTrait;
  use WithPagination;

  public array $calls = [];

  public string $title = '';

  public function boot(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function booted(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function mount(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function rendering(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function rendered(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function hydrateTitle(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function dehydrateTitle(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function updatingTitle(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function updatedTitle(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function mountainView(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function mountForm(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function bootstrapForm(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function bootedOnce(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function renderedList(): void {
    $this->calls[] = __FUNCTION__;
  }

  public function initializeForm(): void {
    $this->calls[] = __FUNCTION__;
  }

}
