<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Fixtures\Component;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\wire\Plugin\Attribute\WireCache;
use Drupal\wire\WireComponentBase;

#[WireCache(tags: ['node_list'])]
class CacheBackendPropertyComponent extends WireComponentBase {

  protected CacheBackendInterface $cache;

}
