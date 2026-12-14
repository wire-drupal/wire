<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\wire\StackMiddleware\RegisterWireMiddleware;
use Drupal\wire\Wire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests the order of the registered Wire features.
 */
#[CoversClass(RegisterWireMiddleware::class)]
#[Group('wire')]
final class RegisterWireMiddlewareTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    $stack = new RequestStack();
    $stack->push(new Request(['search' => 'alpha']));
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('request_stack', $stack);
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
    RegisterWireMiddleware::register();
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testTraitRenderedHookCannotDropTheQueryContexts(): void {
    $component = new RegisterWireMiddlewareTestComponent();

    Wire::dispatch('component.boot', $component);
    Wire::dispatch('component.rendered', $component, NULL);

    $this->assertEqualsCanonicalizing(['url', 'user'], $component->wireCache['#cache']['contexts']);
  }

}

/**
 * Replaces the cache metadata after render.
 */
trait SetsWireCacheOnRender {

  public function renderedSetsWireCacheOnRender(): void {
    $this->setWireCache(['contexts' => ['user']]);
  }

}

/**
 * A component stand-in with a query string property.
 */
final class RegisterWireMiddlewareTestComponent {

  use SetsWireCacheOnRender;

  public string $id = 'register-test';

  public array $wireCache = ['#cache' => ['contexts' => []]];

  public string $search = '';

  public function getQueryString(): array {
    return ['search'];
  }

  public function bootIfNotBooted(): void {}

  protected function setWireCache($cache): void {
    $this->wireCache['#cache'] = $cache;
  }

}
