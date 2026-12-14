<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\wire\StackMiddleware\HydrationMiddleware\HydratePublicProperties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests how public date properties go to the browser.
 */
#[CoversClass(HydratePublicProperties::class)]
#[Group('wire')]
final class HydratePublicPropertiesTest extends TestCase {

  /**
   * The output is the same as DateTimeInterface::RFC7231 gave before PHP 8.5.
   */
  #[DataProvider('dateProvider')]
  public function testDateIsDehydratedInTheRfc7231Format(\DateTimeInterface $date, string $type): void {
    $instance = new class($date) {

      public function __construct(private readonly \DateTimeInterface $date) {}

      public function getPublicPropertiesDefinedBySubClass(): array {
        return ['date' => $this->date];
      }

    };
    $response = (object) ['memo' => []];

    HydratePublicProperties::dehydrate($instance, $response);

    $this->assertSame('Mon, 14 Dec 2026 10:20:30 GMT', $response->memo['data']['date']);
    $this->assertSame($type, $response->memo['dataMeta']['dates']['date']);
  }

  public static function dateProvider(): array {
    return [
      'DateTime in UTC' => [new \DateTime('2026-12-14 10:20:30', new \DateTimeZone('UTC')), 'native'],
      'DateTimeImmutable in UTC' => [new \DateTimeImmutable('2026-12-14 10:20:30', new \DateTimeZone('UTC')), 'nativeImmutable'],
      'other time zone is not converted' => [new \DateTime('2026-12-14 10:20:30', new \DateTimeZone('Europe/Bucharest')), 'native'],
    ];
  }

}
