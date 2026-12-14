<?php

namespace Drupal\wire\StackMiddleware\HydrationMiddleware;

use Drupal\wire\Exceptions\PublicPropertyTypeNotAllowedException;
use Drupal\wire\Wireable;
use Illuminate\Support\Collection;
use Illuminate\Support\Stringable;
use ReflectionProperty;
use DateTimeImmutable;
use DateTime;
use DateTimeInterface;
use DateTimeZone;
use Normalizer;

class HydratePublicProperties implements HydrationMiddleware {

  public static function hydrate($instance, $request) {
    $publicProperties = $request->memo['data'] ?? [];

    $dates = \data_get($request, 'memo.dataMeta.dates', []);
    $timezones = \data_get($request, 'memo.dataMeta.timezones', []);
    $dateClasses = \data_get($request, 'memo.dataMeta.dateClasses', []);
    $collections = \data_get($request, 'memo.dataMeta.collections', []);
    $stringables = \data_get($request, 'memo.dataMeta.stringables', []);
    $wireables = \data_get($request, 'memo.dataMeta.wireables', []);
    $enums = \data_get($request, 'memo.dataMeta.enums', []);

    foreach ($publicProperties as $property => $value) {

      if ($type = \data_get($dates, $property)) {
        $value = static::hydrateDate($value, $type, \data_get($timezones, $property), \data_get($dateClasses, $property));
      }
      elseif (\in_array($property, $collections)) {
        $value = \collect($value);
      }
      elseif ($class = \data_get($enums, $property)) {
        $value = $class::from($value);
      }
      elseif (\in_array($property, $stringables)) {
        $value = new Stringable($value);
      }
      elseif (\in_array($property, $wireables)) {
        /** @var \Drupal\wire\Wireable $type */
        $type = (new \ReflectionClass($instance))
          ?->getProperty($property)
          ?->getType()
          ?->getName();

        \throw_if(\is_null($type), new \Exception(\sprintf('Property "%s" on %s is missing it\'s Wireable typed hinted property', $property, \get_class($instance))));

        $value = $type::fromWire($value);
      }

      static::setProperty($instance, $property, $value);
    }
  }

  protected static function setProperty($instance, $property, $value): void {
    // Do not use reflection for virtual component properties.
    if (!\property_exists($instance, $property)) {
      $instance->$property = $value;
      return;
    }

    $reflection = new ReflectionProperty($instance, $property);
    $type = $reflection->getType();

    // Uninitialized typed properties dehydrate as NULL.
    if ($type && \is_null($value) && !$type->allowsNull()) {
      return;
    }

    if ($reflection->isReadOnly()) {
      // NULL can also mean that the property was not initialized yet.
      if (!$reflection->isInitialized($instance) && !\is_null($value)) {
        $reflection->setValue($instance, $value);
      }
      return;
    }

    $instance->$property = $value;
  }

  protected static function hydrateDate($value, string $type, ?string $timezone, ?string $class): DateTimeInterface {
    $types = [
      'native' => DateTime::class,
      'nativeImmutable' => DateTimeImmutable::class,
    ];

    $date = new $types[$type]($value);
    if ($timezone) {
      $date = $date->setTimezone(new DateTimeZone($timezone));
    }

    if ($class && \is_a($class, $types[$type], TRUE)) {
      $date = $class::createFromInterface($date);
    }

    return $date;
  }

  public static function dehydrate($instance, $response) {
    $publicData = $instance->getPublicPropertiesDefinedBySubClass();

    \data_set($response, 'memo.data', []);
    \data_set($response, 'memo.dataMeta', []);

    \array_walk($publicData, function ($value, $key) use ($instance, $response) {
      if (
        // The value is a supported type, set it in the data, if not, throw an exception for the user.
        \is_bool($value) || \is_null($value) || \is_numeric($value)
      ) {
        \data_set($response, 'memo.data.' . $key, $value);
      }
      elseif (\is_array($value)) {
        // Normalize data so that Safari handles special characters properly without throwing a checksum exception.
        \data_set($response, 'memo.data.' . $key, static::normalizeArray($value));
      }
      elseif (\is_string($value)) {
        // Normalize data so that Safari handles special characters properly without throwing a checksum exception.
        \data_set($response, 'memo.data.' . $key, Normalizer::normalize($value));
      }
      elseif ($value instanceof Wireable) {
        $response->memo['dataMeta']['wireables'][] = $key;
        \data_set($response, 'memo.data.' . $key, $value->toWire());
      }
      else {
        if ($value instanceof Collection) {
          $response->memo['dataMeta']['collections'][] = $key;
          // Normalize data so that Safari handles special characters properly without throwing a checksum exception.
          \data_set($response, 'memo.data.' . $key, static::normalizeCollection($value)->toArray());
        }
        elseif ($value instanceof DateTimeInterface) {
          $type = $value instanceof DateTimeImmutable ? 'nativeImmutable' : 'native';
          $response->memo['dataMeta']['dates'][$key] = $type;
          if (!\in_array(\get_class($value), [DateTime::class, DateTimeImmutable::class], TRUE)) {
            $response->memo['dataMeta']['dateClasses'][$key] = \get_class($value);
          }

          // The offset keeps the instant exact. The name keeps the DST rules.
          $response->memo['dataMeta']['timezones'][$key] = $value->getTimezone()->getName();
          \data_set($response, 'memo.data.' . $key, static::formatDate($value));
        }
        elseif ($value instanceof Stringable) {
          $response->memo['dataMeta']['stringables'][] = $key;

          \data_set($response, 'memo.data.' . $key, $value->__toString());
        }
        elseif (\is_subclass_of($value, 'BackedEnum')) {
          $response->memo['dataMeta']['enums'][$key] = \get_class($value);

          \data_set($response, 'memo.data.' . $key, $value->value);
        }
        else {
          throw new PublicPropertyTypeNotAllowedException($instance->id, $key, $value);
        }
      }
    });
  }

  protected static function formatDate(DateTimeInterface $value): string {
    // The "P" format has no seconds. Historic local mean times have offsets with seconds.
    if ($value->getOffset() % 60 !== 0) {
      $value = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
    }

    return $value->format('Y-m-d\TH:i:s.uP');
  }

  protected static function normalizeArray($value) {
    return \array_map(function ($item) {
      if (\is_string($item)) {
        return Normalizer::normalize($item);
      }

      if (\is_array($item)) {
        return static::normalizeArray($item);
      }

      if ($item instanceof Collection) {
        return static::normalizeCollection($item);
      }

      return $item;
    }, $value);
  }

  protected static function normalizeCollection($value) {
    return $value->map(function ($item) {
      if (\is_string($item)) {
        return Normalizer::normalize($item);
      }

      if (\is_array($item)) {
        return static::normalizeArray($item);
      }

      if ($item instanceof Collection) {
        return static::normalizeCollection($item);
      }

      return $item;
    });
  }

}
