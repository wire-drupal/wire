<?php

namespace Drupal\wire\Exceptions;

class NonPublicComponentMethodCall extends \Exception implements BadRequestExceptionInterface {

  public function __construct($method) {
    parent::__construct('Component method not found: [' . $method . ']');
  }

}
