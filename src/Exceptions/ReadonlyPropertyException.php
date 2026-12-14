<?php

namespace Drupal\wire\Exceptions;

class ReadonlyPropertyException extends \Exception implements BadRequestExceptionInterface {

  public function __construct(string $property, string $component) {
    parent::__construct("Cannot update readonly property [\${$property}] on component: [{$component}]");
  }

}
