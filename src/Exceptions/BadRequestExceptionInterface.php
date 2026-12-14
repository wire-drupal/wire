<?php

namespace Drupal\wire\Exceptions;

/**
 * Marks an exception caused by bad data from the browser.
 *
 * The HTTP connection handler returns these as 400 Bad Request.
 */
interface BadRequestExceptionInterface extends \Throwable {

}
