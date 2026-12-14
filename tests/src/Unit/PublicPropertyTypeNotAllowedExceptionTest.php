<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\wire\Exceptions\PublicPropertyTypeNotAllowedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicPropertyTypeNotAllowedException::class)]
#[Group('wire')]
final class PublicPropertyTypeNotAllowedExceptionTest extends TestCase {

  public function testMessageNamesTheGivenType(): void {
    $message = (new PublicPropertyTypeNotAllowedException('counter', 'node', new \stdClass()))->getMessage();
    $this->assertStringContainsString("Wire component's [counter] public property [node] must be of type: [numeric, string, array, null, or boolean]. [stdClass] given.", $message);
  }

}
