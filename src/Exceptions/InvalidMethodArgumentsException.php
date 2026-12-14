<?php

namespace Drupal\wire\Exceptions;

class InvalidMethodArgumentsException extends \Exception implements BadRequestExceptionInterface {

  public function __construct(string $method, string $component, ?\Throwable $previous = NULL) {
    parent::__construct("Invalid arguments for method [{$method}] on component: [{$component}]", 0, $previous);
  }

}
