<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\wire\Fixtures\Component\TagsOnlyComponent;
use Drupal\wire\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the "to" target of a serialized Wire event.
 */
#[CoversClass(Event::class)]
#[Group('wire')]
final class EventTest extends TestCase {

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testComponentIdIsKept(): void {
    $this->assertSame('counter', (new Event('saved', []))->component('counter')->serialize()['to']);
  }

  public function testComponentInstanceResolvesToItsId(): void {
    $component = new TagsOnlyComponent(['uniqueId' => 'test-id'], 'tags_only', []);
    $this->assertSame('tags_only', (new Event('saved', []))->component($component)->serialize()['to']);
  }

  public function testComponentClassResolvesToItsPluginId(): void {
    $manager = $this->createMock(PluginManagerInterface::class);
    $manager->method('getDefinitions')->willReturn([
      'other' => ['class' => 'Drupal\some\Other'],
      'tags_only' => ['class' => TagsOnlyComponent::class],
    ]);
    $container = new ContainerBuilder();
    $container->set('plugin.manager.wire', $manager);
    \Drupal::setContainer($container);

    $this->assertSame('tags_only', (new Event('saved', []))->component(TagsOnlyComponent::class)->serialize()['to']);
  }

  public function testNoTargetWithoutComponent(): void {
    $this->assertArrayNotHasKey('to', (new Event('saved', ['a']))->serialize());
  }

}
