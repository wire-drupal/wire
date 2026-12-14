<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\wire\Fixtures\Component\CacheBackendPropertyComponent;
use Drupal\Tests\wire\Fixtures\Component\CacheMethodsComponent;
use Drupal\Tests\wire\Fixtures\Component\NoCacheAttributeComponent;
use Drupal\Tests\wire\Fixtures\Component\PermanentComponent;
use Drupal\Tests\wire\Fixtures\Component\SeveralMaxAgesComponent;
use Drupal\Tests\wire\Fixtures\Component\TagsOnlyComponent;
use Drupal\Tests\wire\Fixtures\Component\TwoCacheAttributesComponent;
use Drupal\Tests\wire\Fixtures\Component\UntypedCachePropertyComponent;
use Drupal\wire\Plugin\Attribute\WireCache;
use Drupal\wire\WireComponentBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the cache metadata that #[WireCache] puts on a component.
 */
#[CoversClass(WireComponentBase::class)]
#[CoversClass(WireCache::class)]
#[Group('wire')]
final class WireCacheAttributeTest extends TestCase {

  /**
   * The "#cache" value of a component without #[WireCache] in v1.2.1.
   */
  private const DEFAULT_CACHE = ['#cache' => ['tags' => [], 'contexts' => []]];

  protected function setUp(): void {
    parent::setUp();
    $cacheContextsManager = $this->createMock(CacheContextsManager::class);
    $cacheContextsManager->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContextsManager);
    \Drupal::setContainer($container);
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testNoAttributeKeepsTheDefault(): void {
    $this->assertSame(self::DEFAULT_CACHE, $this->createComponent(NoCacheAttributeComponent::class)->getWireCache());
  }

  public function testTagsOnlyDoesNotSetMaxAge(): void {
    $this->assertSame(
      ['#cache' => ['tags' => ['node_list'], 'contexts' => []]],
      $this->createComponent(TagsOnlyComponent::class)->getWireCache(),
    );
  }

  public function testTwoAttributesAreMerged(): void {
    $this->assertSame(
      ['#cache' => ['tags' => ['node_list', 'user_list'], 'contexts' => ['url.query_args'], 'max-age' => 60]],
      $this->createComponent(TwoCacheAttributesComponent::class)->getWireCache(),
    );
  }

  public function testPermanentMaxAgeIsAnInteger(): void {
    $this->assertSame(Cache::PERMANENT, $this->createComponent(PermanentComponent::class)->getWireCache()['#cache']['max-age']);
  }

  public function testMaxAgeIsTheMinimumOfAllAttributes(): void {
    $this->assertSame(600, $this->createComponent(SeveralMaxAgesComponent::class)->getWireCache()['#cache']['max-age']);
  }

  public function testEachInstanceGetsTheSameMetadata(): void {
    $this->assertSame(
      $this->createComponent(TwoCacheAttributesComponent::class)->getWireCache(),
      $this->createComponent(TwoCacheAttributesComponent::class)->getWireCache(),
    );
  }

  public function testAttributeAddsNoPublicProperty(): void {
    $this->assertSame([], $this->createComponent(TwoCacheAttributesComponent::class)->getPublicPropertiesDefinedBySubClass());
  }

  /**
   * Subclasses that declare their own cache members still load and work.
   */
  #[DataProvider('providerOwnCacheMembers')]
  public function testSubclassCacheMembersDoNotCollide(string $class, array $expected): void {
    $this->assertSame($expected, $this->createComponent($class)->getWireCache());
  }

  public static function providerOwnCacheMembers(): array {
    $nodeList = ['#cache' => ['tags' => ['node_list'], 'contexts' => []]];
    return [
      'protected $cache' => [UntypedCachePropertyComponent::class, self::DEFAULT_CACHE],
      'protected CacheBackendInterface $cache' => [CacheBackendPropertyComponent::class, $nodeList],
      'getCache(), mergeCache(), setCache()' => [CacheMethodsComponent::class, $nodeList],
    ];
  }

  public function testSubclassCacheMethodsKeepTheirBehavior(): void {
    $component = $this->createComponent(CacheMethodsComponent::class);
    $this->assertSame('own getCache', $component->getCache());
    $this->assertSame('own mergeCache', $component->mergeCache([]));
  }

  private function createComponent(string $class): WireComponentBase {
    return new $class(['uniqueId' => 'test-id'], 'test_component', []);
  }

}
