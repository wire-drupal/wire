<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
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
      'offset with seconds' => [new \DateTime('1900-01-01 00:00:00.25', new \DateTimeZone('Europe/Amsterdam')), 'native', '1899-12-31T23:40:28.250000+00:00'],
      'offset with seconds, immutable' => [new \DateTimeImmutable('1850-06-01 12:00:00', new \DateTimeZone('Europe/Bucharest')), 'nativeImmutable', '1850-06-01T10:15:36.000000+00:00'],
      'negative timestamp with microseconds' => [new \DateTime('1960-01-01 00:00:00.123456', new \DateTimeZone('UTC')), 'native', '1960-01-01T00:00:00.123456+00:00'],
      'Carbon' => [new Carbon('2026-07-14 10:20:30.5', 'Europe/Bucharest'), 'native', '2026-07-14T10:20:30.500000+03:00'],
      'CarbonImmutable' => [new CarbonImmutable('2026-12-14 10:20:30', 'America/New_York'), 'nativeImmutable', '2026-12-14T10:20:30.000000-05:00'],
      'subclass of DateTimeImmutable' => [new TestDate('2026-12-14 10:20:30', new \DateTimeZone('UTC'), new \stdClass()), 'nativeImmutable', '2026-12-14T10:20:30.000000+00:00'],
    ];
  }

  public function testDateClassIsStoredOnlyForSubclasses(): void {
    $response = (object) ['memo' => []];

    HydratePublicProperties::dehydrate(self::componentWith([
      'plain' => new \DateTime(),
      'carbon' => new Carbon(),
    ]), $response);

    $this->assertSame(['carbon' => Carbon::class], $response->memo['dataMeta']['dateClasses']);
  }

  /**
   * Pages rendered before a deploy send the older formats.
   */
  #[DataProvider('olderDateFormatProvider')]
  public function testOlderDateFormatsStillHydrate(string $value, ?string $timezone, string $expectedTimestamp, string $expectedTimezone): void {
    $request = self::request(['date' => $value]);
    $request->memo['dataMeta']['dates']['date'] = 'nativeImmutable';
    if ($timezone) {
      $request->memo['dataMeta']['timezones']['date'] = $timezone;
    }

    $instance = new class {

      public ?\DateTimeImmutable $date = NULL;

    };
    HydratePublicProperties::hydrate($instance, $request);

    $this->assertSame($expectedTimestamp, $instance->date->format('U.u'));
    $this->assertSame($expectedTimezone, $instance->date->getTimezone()->getName());
  }

  public static function olderDateFormatProvider(): array {
    return [
      'before 1.3' => ['Mon, 14 Dec 2026 10:20:30 GMT', NULL, '1797243630.000000', 'GMT'],
      'ISO with local offset' => ['2026-07-14T10:20:30.500000+03:00', 'Europe/Bucharest', '1784013630.500000', 'Europe/Bucharest'],
    ];
  }

  /**
   * The checksum covers dataMeta, but Wire still creates only date classes.
   */
  #[DataProvider('invalidDateClassProvider')]
  public function testDateClassMustBeADateOfTheSameKind(string $type, string $class, string $expected): void {
    $request = self::request(['date' => '2026-12-14T10:20:30.000000+00:00']);
    $request->memo['dataMeta']['dates']['date'] = $type;
    $request->memo['dataMeta']['dateClasses']['date'] = $class;

    $instance = new class {

      public mixed $date = NULL;

    };
    HydratePublicProperties::hydrate($instance, $request);

    $this->assertSame($expected, \get_class($instance->date));
  }

  public static function invalidDateClassProvider(): array {
    return [
      'not a date' => ['native', \ArrayObject::class, \DateTime::class],
      'unknown class' => ['native', 'Drupal\\wire\\Missing', \DateTime::class],
      'mutable class for an immutable date' => ['nativeImmutable', Carbon::class, \DateTimeImmutable::class],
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

  public function testInitializedReadonlyPropertyIsNotChanged(): void {
    $instance = new class {

      public readonly ?string $nullable;

      public readonly string $name;

      public readonly \DateTimeImmutable $date;

      public function __construct() {
        $this->nullable = 'a';
        $this->name = 'b';
        $this->date = new \DateTimeImmutable('@0');
      }

    };

    $request = self::request(['nullable' => NULL, 'name' => 'changed', 'date' => '2026-12-14T10:20:30.000000+00:00']);
    $request->memo['dataMeta']['dates']['date'] = 'nativeImmutable';
    HydratePublicProperties::hydrate($instance, $request);

    $this->assertSame('a', $instance->nullable);
    $this->assertSame('b', $instance->name);
    $this->assertSame('0', $instance->date->format('U'));
  }

  /**
   * A readonly property that mount() sets is not set on later requests.
   */
  public function testUninitializedReadonlyPropertyGetsTheValue(): void {
    $instance = new class {

      public readonly ?string $name;

      public readonly ?string $empty;

      public readonly \DateTimeImmutable $date;

    };

    $request = self::request(['name' => 'x', 'empty' => NULL, 'date' => '2026-12-14T10:20:30.000000+00:00']);
    $request->memo['dataMeta']['dates']['date'] = 'nativeImmutable';
    HydratePublicProperties::hydrate($instance, $request);

    $this->assertSame('x', $instance->name);
    $this->assertFalse((new \ReflectionProperty($instance, 'empty'))->isInitialized($instance));
    $this->assertSame('2026-12-14 10:20:30', $instance->date->format('Y-m-d H:i:s'));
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

/**
 * A date class with a constructor that Wire cannot call.
 */
final class TestDate extends \DateTimeImmutable {

  public function __construct(string $datetime, \DateTimeZone $timezone, object $required) {
    parent::__construct($datetime, $timezone);
  }

}
