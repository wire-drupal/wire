<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\wire\StackMiddleware\HydrationMiddleware\HydratePublicProperties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests how public properties go to the browser and back.
 */
#[CoversClass(HydratePublicProperties::class)]
#[Group('wire')]
final class HydratePublicPropertiesTest extends TestCase {

  #[DataProvider('dateProvider')]
  public function testDateIsDehydratedWithItsTimeZone(\DateTimeInterface $date, string $type, string $expected): void {
    $response = (object) ['memo' => []];

    HydratePublicProperties::dehydrate(self::componentWith(['date' => $date]), $response);

    $this->assertSame($expected, $response->memo['data']['date']);
    $this->assertSame($type, $response->memo['dataMeta']['dates']['date']);
  }

  #[DataProvider('dateProvider')]
  public function testDateRoundTripKeepsInstantAndTimeZone(\DateTimeInterface $date): void {
    $response = (object) ['memo' => []];
    HydratePublicProperties::dehydrate(self::componentWith(['date' => $date]), $response);

    $instance = new class {

      public ?\DateTimeInterface $date = NULL;

    };
    HydratePublicProperties::hydrate($instance, $response);
    HydratePublicProperties::hydrate($instance, $response);

    $this->assertInstanceOf(\get_class($date), $instance->date);
    $this->assertSame($date->format('U.u'), $instance->date->format('U.u'));
    $this->assertSame($date->getTimezone()->getName(), $instance->date->getTimezone()->getName());
  }

  public static function dateProvider(): array {
    return [
      'DateTime in UTC' => [new \DateTime('2026-12-14 10:20:30', new \DateTimeZone('UTC')), 'native', '2026-12-14T10:20:30.000000+00:00'],
      'DateTimeImmutable in UTC' => [new \DateTimeImmutable('2026-12-14 10:20:30', new \DateTimeZone('UTC')), 'nativeImmutable', '2026-12-14T10:20:30.000000+00:00'],
      'named time zone' => [new \DateTime('2026-07-14 10:20:30.5', new \DateTimeZone('Europe/Bucharest')), 'native', '2026-07-14T10:20:30.500000+03:00'],
      'repeated DST hour' => [(new \DateTime('2026-10-25 00:30:00', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Bucharest')), 'native', '2026-10-25T03:30:00.000000+03:00'],
      'repeated DST hour, second time' => [(new \DateTime('2026-10-25 01:30:00', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Bucharest')), 'native', '2026-10-25T03:30:00.000000+02:00'],
      'offset time zone' => [new \DateTimeImmutable('2026-12-14 10:20:30', new \DateTimeZone('+05:30')), 'nativeImmutable', '2026-12-14T10:20:30.000000+05:30'],
    ];
  }

  public function testNullableTypedPropertyAcceptsNull(): void {
    $instance = new class {

      public ?string $name = 'x';

      public mixed $any = 'y';

    };

    HydratePublicProperties::hydrate($instance, self::request(['name' => NULL, 'any' => NULL]));

    $this->assertNull($instance->name);
    $this->assertNull($instance->any);
  }

  public function testNonNullableTypedPropertyIgnoresNull(): void {
    $instance = new class {

      public int $count = 3;

      public int $uninitialized;

    };

    HydratePublicProperties::hydrate($instance, self::request(['count' => NULL, 'uninitialized' => NULL]));

    $this->assertSame(3, $instance->count);
    $this->assertFalse((new \ReflectionProperty($instance, 'uninitialized'))->isInitialized($instance));
  }

  private static function componentWith(array $properties): object {
    return new class($properties) {

      public function __construct(private readonly array $properties) {}

      public function getPublicPropertiesDefinedBySubClass(): array {
        return $this->properties;
      }

    };
  }

  private static function request(array $data): object {
    return (object) ['memo' => ['data' => $data]];
  }

}
