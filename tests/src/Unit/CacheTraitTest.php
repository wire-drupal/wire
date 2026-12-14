<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Cache\Cache;
use Drupal\wire\CacheTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the max-age and tags handling of CacheTrait.
 */
#[Group('wire')]
final class CacheTraitTest extends TestCase {

  public function testFirstMaxAgeIsStoredAsInteger(): void {
    $this->assertSame(['max-age' => 300], $this->withMaxAges('300')->getCache());
  }

  public function testRepeatedMaxAgeKeepsTheMinimum(): void {
    $this->assertSame(['max-age' => 60], $this->withMaxAges('300', '60', '600')->getCache());
  }

  public function testPermanentDoesNotOverrideAFiniteMaxAge(): void {
    $this->assertSame(['max-age' => 60], $this->withMaxAges((string) Cache::PERMANENT, '60', (string) Cache::PERMANENT)->getCache());
  }

  public function testOnlyPermanentStaysPermanent(): void {
    $this->assertSame(['max-age' => Cache::PERMANENT], $this->withMaxAges((string) Cache::PERMANENT, (string) Cache::PERMANENT)->getCache());
  }

  public function testTagsAreMerged(): void {
    $subject = $this->subject();
    $subject->set('tags', ['node_list', 'user:1']);
    $subject->set('tags', ['node_list', 'config:a']);
    $this->assertSame(['tags' => ['node_list', 'user:1', 'config:a']], $subject->getCache());
  }

  private function withMaxAges(string ...$maxAges): object {
    $subject = $this->subject();
    foreach ($maxAges as $maxAge) {
      $subject->set('max-age', $maxAge);
    }
    return $subject;
  }

  private function subject(): object {
    return new class {
      use CacheTrait;

      public function set(string $type, string|array $value): void {
        $this->setCache($type, $value);
      }

    };
  }

}
