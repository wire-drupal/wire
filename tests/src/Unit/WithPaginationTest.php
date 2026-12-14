<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\wire\WithPagination;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests the pagination trait.
 */
#[CoversTrait(WithPagination::class)]
#[Group('wire')]
final class WithPaginationTest extends TestCase {

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  #[DataProvider('queryProvider')]
  public function testPageComesFromTheQuery(array $query, int $expected): void {
    $this->setRequest($query);
    $component = $this->component();

    $component->initializeWithPagination();

    $this->assertSame($expected, $component->page);
  }

  public static function queryProvider(): array {
    return [
      'no query' => [[], 0],
      'page 3' => [['page' => '3'], 3],
      // Views pager format: one page per pager element, Wire takes element 0.
      'first value of a Views multi-pager query' => [['page' => '2,5'], 2],
      'negative' => [['page' => '-4'], 0],
      'not a number' => [['page' => 'abc'], 0],
      'array falls back to page 0' => [['page' => ['1']], 0],
    ];
  }

  public function testPageVariesTheCacheByTheQueryArgument(): void {
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
    $component = $this->component();

    $component->renderedWithPagination();

    $this->assertEqualsCanonicalizing(['user', 'url.query_args:page'], $component->wireCache['#cache']['contexts']);
  }

  public function testPagerIdPropertyIsHonoured(): void {
    $this->setRequest(['page' => '7', 'items' => '3']);
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    \Drupal::getContainer()->set('cache_contexts_manager', $contexts);
    $component = new class {

      use WithPagination;

      protected string $pagerId = 'items';

      public array $wireCache = ['#cache' => ['contexts' => []]];

      public array $calls = [];

      public function updatedPaginators($page, $pagerId): void {
        $this->calls[] = [$page, $pagerId];
      }

    };

    $component->initializeWithPagination();
    $component->renderedWithPagination();
    $component->nextPage();

    $this->assertSame(4, $component->page);
    $this->assertSame([[4, 'items']], $component->calls);
    $this->assertSame(['url.query_args:items'], $component->wireCache['#cache']['contexts']);
  }

  public function testPagerIdMethodOverride(): void {
    $this->setRequest(['page' => '7', 'products' => '2']);
    $component = new class {

      use WithPagination;

      protected function pagerId(): string {
        return 'products';
      }

    };

    $component->initializeWithPagination();

    $this->assertSame(2, $component->page);
  }

  public function testPageMethodsCallTheHooks(): void {
    $component = $this->component();

    $component->nextPage();
    $component->nextPage();
    $component->previousPage();
    $component->gotoPage('4');
    $component->resetPage();

    $this->assertSame(0, $component->page);
    $this->assertSame([
      ['updatingPaginators', 1, 'page'], ['updatingPage', 1], ['updatedPaginators', 1, 'page'], ['updatedPage', 1],
      ['updatingPaginators', 2, 'page'], ['updatingPage', 2], ['updatedPaginators', 2, 'page'], ['updatedPage', 2],
      ['updatingPaginators', 1, 'page'], ['updatingPage', 1], ['updatedPaginators', 1, 'page'], ['updatedPage', 1],
      ['updatingPaginators', 4, 'page'], ['updatingPage', 4], ['updatedPaginators', 4, 'page'], ['updatedPage', 4],
      ['updatingPaginators', 0, 'page'], ['updatingPage', 0], ['updatedPaginators', 0, 'page'], ['updatedPage', 0],
    ], $component->calls);
  }

  private function setRequest(array $query): void {
    $stack = new RequestStack();
    $stack->push(new Request($query));
    $container = new ContainerBuilder();
    $container->set('request_stack', $stack);
    \Drupal::setContainer($container);
  }

  private function component(): object {
    return new class {

      use WithPagination;

      public array $calls = [];

      public array $wireCache = ['#cache' => ['contexts' => ['user']]];

      public function updatingPaginators($page, $pagerId): void {
        $this->calls[] = ['updatingPaginators', $page, $pagerId];
      }

      public function updatedPaginators($page, $pagerId): void {
        $this->calls[] = ['updatedPaginators', $page, $pagerId];
      }

      public function updatingPage($page): void {
        $this->calls[] = ['updatingPage', $page];
      }

      public function updatedPage($page): void {
        $this->calls[] = ['updatedPage', $page];
      }

    };
  }

}
