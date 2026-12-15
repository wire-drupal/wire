<?php

namespace Drupal\wire\ComponentConcerns;

use Drupal\wire\Exceptions\InvalidMethodArgumentsException;
use Drupal\wire\Exceptions\InvalidPropertyValueException;
use Drupal\wire\Exceptions\MissingFileUploadsTraitException;
use Drupal\wire\Wire;
use Drupal\wire\Exceptions\MethodNotFoundException;
use Drupal\wire\Exceptions\NonPublicComponentMethodCall;
use Drupal\wire\Exceptions\PublicPropertyNotFoundException;
use Drupal\wire\Exceptions\ReadonlyPropertyException;
use Drupal\wire\StackMiddleware\HydrationMiddleware\HashDataPropertiesForDirtyDetection;

trait HandlesActions {

  public function syncInput($name, $value, $rehash = TRUE) {
    $propertyName = $this->beforeFirstDot($name);

    \throw_if(
      \property_exists($this, $propertyName) && (new \ReflectionProperty($this, $propertyName))->isReadOnly(),
      new ReadonlyPropertyException($propertyName, $this::getId())
    );

    $this->callBeforeAndAfterSyncHooks($name, $value, function ($name, $value) use ($propertyName, $rehash) {
      \throw_unless(
        $this->propertyIsPublicAndNotDefinedOnBaseClass($propertyName),
        new PublicPropertyNotFoundException($propertyName, $this::getId())
      );

      try {
        if ($this->containsDots($name)) {
          // Strip away model name.
          $keyName = $this->afterFirstDot($name);
          // Get model attribute to be filled.
          $targetKey = $this->beforeFirstDot($keyName);

          // Get existing data from model property.
          $results = [];
          $results[$targetKey] = \data_get($this->{$propertyName}, $targetKey, []);

          // Merge in new data.
          \data_set($results, $keyName, $value);

          // Re-assign data to model.
          \data_set($this->{$propertyName}, $targetKey, $results[$targetKey]);
        }
        else {
          $this->{$name} = $value;
        }
      }
      catch (\TypeError $e) {
        throw new InvalidPropertyValueException($name, $this::getId(), $e);
      }

      // Hash the stored value, not the client value. A typed property
      // converts the value ('1.' to 1.0), and the dirty check hashes the
      // value that goes back to the browser.
      if ($rehash) {
        $storedValue = $this->containsDots($name)
          ? \data_get($this->{$propertyName}, $this->afterFirstDot($name))
          : $this->{$name};

        HashDataPropertiesForDirtyDetection::rehashProperty($name, $storedValue, $this);
      }
    });
  }

  protected function callBeforeAndAfterSyncHooks($name, $value, $callback) {
    $name = Wire::str($name);

    $propertyName = $name->studly()->before('.');
    $keyAfterFirstDot = $name->contains('.') ? $name->after('.')->__toString() : NULL;
    $keyAfterLastDot = $name->contains('.') ? $name->afterLast('.')->__toString() : NULL;

    $beforeMethod = 'updating' . $propertyName;
    $afterMethod = 'updated' . $propertyName;

    $beforeNestedMethod = $name->contains('.')
      ? 'updating' . $name->replace('.', '_')->studly()
      : FALSE;

    $afterNestedMethod = $name->contains('.')
      ? 'updated' . $name->replace('.', '_')->studly()
      : FALSE;

    $name = $name->__toString();

    if (\method_exists($this, 'updating')) {
      $this->callWithClientArguments('updating', [$name, $value]);
    }

    if (\method_exists($this, $beforeMethod)) {
      $this->callWithClientArguments($beforeMethod, [$value, $keyAfterFirstDot]);
    }

    if ($beforeNestedMethod && \method_exists($this, $beforeNestedMethod)) {
      $this->callWithClientArguments($beforeNestedMethod, [$value, $keyAfterLastDot]);
    }

    Wire::dispatch('component.updating', $this, $name, $value);

    $callback($name, $value);

    if (\method_exists($this, 'updated')) {
      $this->callWithClientArguments('updated', [$name, $value]);
    }

    if (\method_exists($this, $afterMethod)) {
      $this->callWithClientArguments($afterMethod, [$value, $keyAfterFirstDot]);
    }

    if ($afterNestedMethod && \method_exists($this, $afterNestedMethod)) {
      $this->callWithClientArguments($afterNestedMethod, [$value, $keyAfterLastDot]);
    }

    Wire::dispatch('component.updated', $this, $name, $value);
  }

  public function callMethod($method, $params = [], $captureReturnValueCallback = NULL) {
    $method = \trim($method);

    switch ($method) {
      case '$sync':
        $prop = \array_shift($params);
        $this->syncInput($prop, \head($params));

        return;

      case '$set':
        $prop = \array_shift($params);
        $this->syncInput($prop, \head($params), $rehash = FALSE);

        return;

      case '$toggle':
        $prop = \array_shift($params);
        $propertyName = $this->beforeFirstDot($prop);
        \throw_unless(
          $this->propertyIsPublicAndNotDefinedOnBaseClass($propertyName),
          new PublicPropertyNotFoundException($propertyName, $this::getId())
        );

        if ($this->containsDots($prop)) {
          $targetKey = $this->afterFirstDot($prop);
          $currentValue = \data_get($this->{$propertyName}, $targetKey);
        }
        else {
          $currentValue = $this->{$prop};
        }

        $this->syncInput($prop, !$currentValue, $rehash = FALSE);

        return;

      case '$refresh':
        return;
    }

    if (!\method_exists($this, $method)) {
      \throw_if($method === 'startUpload', new MissingFileUploadsTraitException($this::getId()));
      throw new MethodNotFoundException($method, $this::getId());
    }

    \throw_unless($this->methodIsPublicAndNotDefinedOnBaseClass($method), new NonPublicComponentMethodCall($method));

    $returned = $this->callWithClientArguments($method, \array_values($params));
    $captureReturnValueCallback && $captureReturnValueCallback($returned);
  }

  /**
   * Calls a method with arguments from the browser.
   *
   * PHP checks the arguments before the method body runs. So when the call
   * fails with a TypeError and the arguments do not fit the signature, the
   * error comes from the arguments, not from the method body.
   */
  private function callWithClientArguments(string $method, array $arguments): mixed {
    try {
      return $this->{$method}(...$arguments);
    }
    catch (\TypeError $e) {
      if (\method_exists($this, $method) && !self::argumentsFit(new \ReflectionMethod($this, $method), $arguments)) {
        throw new InvalidMethodArgumentsException($method, $this::getId(), $e);
      }
      throw $e;
    }
  }

  private static function argumentsFit(\ReflectionMethod $method, array $arguments): bool {
    if (\count($arguments) < $method->getNumberOfRequiredParameters()) {
      return FALSE;
    }

    foreach ($method->getParameters() as $position => $parameter) {
      $values = $parameter->isVariadic()
        ? \array_slice($arguments, $position)
        : \array_slice($arguments, $position, 1);

      foreach ($values as $value) {
        if (!self::valueFitsType($value, $parameter->getType(), $method->getDeclaringClass())) {
          return FALSE;
        }
      }
    }

    return TRUE;
  }

  private static function valueFitsType(mixed $value, ?\ReflectionType $type, \ReflectionClass $class): bool {
    if ($type === NULL) {
      return TRUE;
    }

    if ($type instanceof \ReflectionUnionType) {
      foreach ($type->getTypes() as $subType) {
        if (self::valueFitsType($value, $subType, $class)) {
          return TRUE;
        }
      }
      return FALSE;
    }

    if ($type instanceof \ReflectionIntersectionType) {
      foreach ($type->getTypes() as $subType) {
        if (!self::valueFitsType($value, $subType, $class)) {
          return FALSE;
        }
      }
      return TRUE;
    }

    if ($value === NULL) {
      return $type->allowsNull();
    }

    $name = $type->getName();
    if (!$type->isBuiltin()) {
      $name = match (\strtolower($name)) {
        'self' => $class->getName(),
        'parent' => $class->getParentClass() ? $class->getParentClass()->getName() : $name,
        default => $name,
      };
      return $value instanceof $name;
    }

    // This file does not declare strict_types, so these closures convert
    // scalars like PHP does for the real call.
    $scalars = [
      'int' => static fn(int $v) => $v,
      'float' => static fn(float $v) => $v,
      'string' => static fn(string $v) => $v,
      'bool' => static fn(bool $v) => $v,
    ];

    if (isset($scalars[$name])) {
      try {
        @$scalars[$name]($value);
        return TRUE;
      }
      catch (\TypeError) {
        return FALSE;
      }
    }

    return match ($name) {
      'mixed' => TRUE,
      'array' => \is_array($value),
      'iterable' => \is_iterable($value),
      'object' => \is_object($value),
      'callable' => \is_callable($value),
      'true' => $value === TRUE,
      'false' => $value === FALSE,
      default => TRUE,
    };
  }

  protected function methodIsPublicAndNotDefinedOnBaseClass($methodName) {
    return \collect((new \ReflectionClass($this))->getMethods(\ReflectionMethod::IS_PUBLIC))
        ->reject(function ($method) {
          // The "render" method is a special case. This method might be called by event listeners or other ways.
          if ($method === 'render') {
            return FALSE;
          }

          return $method->class === self::class;
        })
        ->pluck('name')
        ->search($methodName) !== FALSE;
  }

}
