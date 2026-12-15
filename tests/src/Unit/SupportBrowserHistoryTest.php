<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\wire\Features\SupportBrowserHistory;
use Drupal\wire\Request as WireRequest;
use Drupal\wire\Response;
use Drupal\wire\Wire;
use Drupal\wire\WireComponentInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
    $this->setUpWithQuery(['search' => 'beta']);
  }

  private function setUpWithQuery(array $query, string $uri = '/', array $server = []): void {
    $stack = new RequestStack();
    $stack->push(Request::create($uri, 'GET', $query, [], [], $server));
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn(NULL);
    $container = new ContainerBuilder();
    $container->set('request_stack', $stack);
    $container->set('cache_contexts_manager', $contexts);
    $container->set('current_route_match', $routeMatch);
    \Drupal::setContainer($container);
    SupportBrowserHistory::init();
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testQueryStringVariesTheCacheByTheWholeUrl(): void {
    $component = new class {

      public array $wireCache = ['#cache' => ['tags' => [], 'contexts' => ['user']]];

      public $search = '';

      public int $page = 0;

      public function getQueryString(): array {
        return ['search', 'page' => ['as' => 'p']];
      }

    };

    Wire::dispatch('component.hydrate.initial', $component);
    // setWireCache() in mount() replaces the cache metadata.
    $component->wireCache['#cache'] = ['contexts' => ['user']];
    Wire::dispatch('component.rendered', $component, NULL);

    $this->assertEqualsCanonicalizing(['url', 'user'], $component->wireCache['#cache']['contexts']);
    $this->assertSame('beta', $component->search);
  }

  public function testCachedPathCannotCarryOtherQueryArguments(): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery(['search' => 'alpha', 'token' => 'SECRET1']);
    $component = new class {

      public array $wireCache = ['#cache' => ['contexts' => []]];

      public $search = '';

      public function getQueryString(): array {
        return ['search'];
      }

    };

    Wire::dispatch('component.hydrate.initial', $component);
    Wire::dispatch('component.rendered', $component, NULL);

    // effects.path holds the full URL, so the cache must vary by all of it.
    $this->assertContains('url', $component->wireCache['#cache']['contexts']);
    $this->assertNotContains('url.query_args:search', $component->wireCache['#cache']['contexts']);
  }

  #[DataProvider('queryValueProvider')]
  public function testQueryValuesRoundTrip(string $property, mixed $query, mixed $expected): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery([$property => $query]);
    $component = new class {

      public $untyped;

      public string $text = '';

      public ?string $nullableText = NULL;

      public bool $flag = FALSE;

      public int $number = 0;

      public array $list = [];

      public function getQueryString(): array {
        return ['untyped', 'text', 'nullableText', 'flag', 'number', 'list'];
      }

    };

    Wire::dispatch('component.hydrate.initial', $component);

    $this->assertSame($expected, $component->{$property});
  }

  public static function queryValueProvider(): array {
    return [
      'space' => ['untyped', 'hello world', 'hello world'],
      'dot' => ['untyped', 'v1.2', 'v1.2'],
      'ampersand' => ['untyped', 'a&b', 'a&b'],
      'brackets' => ['untyped', '[x]', '[x]'],
      'plus' => ['untyped', 'a+b', 'a+b'],
      'dirty value' => ['untyped', '1?untyped=1', 1],
      'question mark is kept' => ['untyped', 'why?', 'why?'],
      'other key after a question mark is kept' => ['untyped', 'a?b=c', 'a?b=c'],
      'untyped number is decoded' => ['untyped', '1.20', 1.2],
      'string keeps a number' => ['text', '1.20', '1.20'],
      'string keeps true' => ['text', 'true', 'true'],
      'string keeps JSON' => ['text', '["x"]', '["x"]'],
      'string keeps a dot' => ['text', 'v1.2', 'v1.2'],
      'string dirty value' => ['text', '2?text=2', '2'],
      'string keeps a question mark' => ['text', 'why? because', 'why? because'],
      'array on a string keeps the default' => ['text', ['x'], ''],
      'text on an int keeps the default' => ['number', 'abc', 0],
      'text on an array keeps the default' => ['list', 'x', []],
      'nullable string keeps a number' => ['nullableText', '007', '007'],
      'nullable string keeps an integer' => ['nullableText', '10', '10'],
      'bool false' => ['flag', 'false', FALSE],
      'int' => ['number', '3', 3],
      'array' => ['list', ['a b', '1.2'], ['a b', '1.2']],
    ];
  }

  public function testDirtyValueUsesTheAlias(): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery(['p' => '3?p=3', 'q' => 'x?p=1']);
    $component = new class {

      public string $page = '';

      public string $search = '';

      public function getQueryString(): array {
        return ['page' => ['as' => 'p'], 'search' => ['as' => 'q']];
      }

    };

    Wire::dispatch('component.hydrate.initial', $component);

    $this->assertSame('3', $component->page);
    $this->assertSame('x?p=1', $component->search);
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


  public function testPageRequestSendsThePath(): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery(['search' => 'kiwi'], 'http://example.com/wire-matrix/demo');

    $response = $this->dehydrateInitial();

    $this->assertSame('http://example.com/wire-matrix/demo?search=kiwi', $response->effects['path']);
  }

  #[DataProvider('drupalAjaxRequestProvider')]
  public function testDrupalAjaxRequestSendsNoPath(array $query, array $server): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery(['search' => 'kiwi'] + $query, 'http://example.com/wire-matrix/demo', $server);

    $response = $this->dehydrateInitial();

    $this->assertArrayNotHasKey('path', $response->effects);
  }

  public static function drupalAjaxRequestProvider(): array {
    return [
      'modal' => [['_wrapper_format' => 'drupal_modal'], []],
      'dialog' => [['_wrapper_format' => 'drupal_dialog'], []],
      'ajax' => [['_wrapper_format' => 'drupal_ajax'], []],
    ];
  }

  public function testXhrHeaderAloneStillSendsThePath(): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery(['search' => 'kiwi'], 'http://example.com/wire-matrix/demo', [
      'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
    ]);

    $response = $this->dehydrateInitial();

    // The page caches do not vary by this header, so it must not change the output.
    $this->assertSame('http://example.com/wire-matrix/demo?search=kiwi', $response->effects['path']);
  }

  public function testWireRequestTakesThePathFromTheReferer(): void {
    \Drupal::unsetContainer();
    $this->setUpWithQuery([], 'http://example.com/wire/message', [
      'HTTP_X_WIRE' => 'true',
      'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
      'HTTP_REFERER' => 'http://example.com/wire-matrix/demo?search=old',
    ]);

    $response = $this->dehydrateInitial();

    // The x-wire branch ignores the XHR header and uses the Referer.
    $this->assertSame('http://example.com/wire-matrix/demo?search=kiwi', $response->effects['path']);
  }

  private function dehydrateInitial(): Response {
    $component = new class implements WireComponentInterface {

      public $search = 'kiwi';

      public function getQueryString(): array {
        return ['search'];
      }

      public function getId(): string {
        return 'test';
      }

      public function access(): bool {
        return TRUE;
      }

      public function getPluginId() {
        return 'test';
      }

      public function getPluginDefinition() {
        return [];
      }

    };
    $response = Response::fromRequest(new WireRequest([
      'fingerprint' => ['id' => 'test', 'name' => 'test'],
      'updates' => [],
      'serverMemo' => ['data' => []],
    ]));

    Wire::dispatch('component.dehydrate.initial', $component, $response);

    return $response;
  }

}
