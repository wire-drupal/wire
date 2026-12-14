<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\wire\Features\SupportBrowserHistory;
use Drupal\wire\Wire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests that query-string properties vary the cache by their query argument.
 */
#[CoversClass(SupportBrowserHistory::class)]
#[Group('wire')]
final class SupportBrowserHistoryTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    $stack = new RequestStack();
    $stack->push(new Request(['search' => 'beta']));
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('request_stack', $stack);
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
    SupportBrowserHistory::init();
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testQueryArgumentsBecomeCacheContexts(): void {
    $component = new class {

      public array $wireCache = ['#cache' => ['tags' => [], 'contexts' => ['user']]];

      public string $search = '';

      public int $page = 0;

      public function getQueryString(): array {
        return ['search', 'page' => ['as' => 'p']];
      }

    };

    Wire::dispatch('component.hydrate.initial', $component);
    // setWireCache() in mount() replaces the cache metadata.
    $component->wireCache['#cache'] = ['contexts' => ['user']];
    Wire::dispatch('component.rendered', $component, NULL);

    $this->assertEqualsCanonicalizing(['url.query_args:p', 'url.query_args:search', 'user'], $component->wireCache['#cache']['contexts']);
    $this->assertSame('beta', $component->search);
  }

  public function testNoQueryStringAddsNoContext(): void {
    $component = new class {

      public array $wireCache = ['#cache' => ['tags' => [], 'contexts' => []]];

      public function getQueryString(): array {
        return [];
      }

    };

    Wire::dispatch('component.hydrate.initial', $component);
    Wire::dispatch('component.rendered', $component, NULL);

    $this->assertSame([], $component->wireCache['#cache']['contexts']);
  }

}
