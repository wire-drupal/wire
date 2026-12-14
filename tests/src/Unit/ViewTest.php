<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Template\TwigEnvironment;
use Drupal\wire\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that each View keeps its own template and data.
 */
#[CoversClass(View::class)]
#[Group('wire')]
final class ViewTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    $twig = $this->createMock(TwigEnvironment::class);
    $twig->method('renderInline')->willReturnCallback(
      fn(string $template, array $data) => \strtok($template, PHP_EOL) . '|' . \json_encode($data),
    );
    $container = new ContainerBuilder();
    $container->set('twig', $twig);
    \Drupal::setContainer($container);
    (new \ReflectionProperty(View::class, 'twigEnvironment'))->setValue(NULL, NULL);
  }

  protected function tearDown(): void {
    (new \ReflectionProperty(View::class, 'twigEnvironment'))->setValue(NULL, NULL);
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testViewBuiltFirstRendersItsOwnTemplate(): void {
    $parent = View::fromString('parent', ['a' => 1]);
    $child = View::fromString('child', ['b' => 2]);

    $this->assertSame('parent|{"a":1,"c":3}', $parent->render(['c' => 3]));
    $this->assertSame('child|{"b":2}', $child->render());
  }

}
