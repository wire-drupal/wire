<?php

namespace Drupal\wire\Exceptions;

class InvalidPropertyValueException extends \Exception implements BadRequestExceptionInterface {

  public function __construct(string $property, string $component, ?\Throwable $previous = NULL) {
    parent::__construct("Invalid value for public property [\${$property}] on component: [{$component}]", 0, $previous);
  }

}
