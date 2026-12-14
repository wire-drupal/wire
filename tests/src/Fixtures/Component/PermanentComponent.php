<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Fixtures\Component;

use Drupal\Core\Cache\Cache;
use Drupal\wire\Plugin\Attribute\WireCache;
use Drupal\wire\WireComponentBase;

#[WireCache(tags: ['node_list'], maxAge: Cache::PERMANENT)]
class PermanentComponent extends WireComponentBase {

}
