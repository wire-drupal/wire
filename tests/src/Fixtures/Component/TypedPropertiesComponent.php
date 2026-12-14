<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Fixtures\Component;

use Drupal\wire\WireComponentBase;

class TypedPropertiesComponent extends WireComponentBase {

  public int $count = 0;

  public bool $open = FALSE;

  protected bool $secret = FALSE;

  public function increment(): void {
    $this->count++;
  }

  protected function hidden(): void {}

}
