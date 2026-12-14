<?php

namespace Drupal\wire\Exceptions;

class DirectlyCallingLifecycleHooksNotAllowedException extends \Exception implements BadRequestExceptionInterface {

  public function __construct($method, $component) {
    parent::__construct(
      "Unable to call lifecycle method [{$method}] directly on component: [{$component}]"
    );
  }

}
