<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Fixtures\Component;

use Drupal\wire\Plugin\Attribute\WireCache;
use Drupal\wire\WireComponentBase;

#[WireCache(tags: ['node_list'])]
class CacheMethodsComponent extends WireComponentBase {

  public function getCache() {
    return 'own getCache';
  }

  public function mergeCache($cache) {
    return 'own mergeCache';
  }

  public function setCache($type, $value, $extra) {
    throw new \LogicException('The base class must not call setCache().');
  }

}
