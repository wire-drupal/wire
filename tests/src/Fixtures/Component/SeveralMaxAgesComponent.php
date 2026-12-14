<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Fixtures\Component;

use Drupal\Core\Cache\Cache;
use Drupal\wire\Plugin\Attribute\WireCache;
use Drupal\wire\WireComponentBase;

#[WireCache(maxAge: 3600)]
#[WireCache(maxAge: Cache::PERMANENT)]
#[WireCache(tags: ['node_list'])]
#[WireCache(maxAge: 600)]
class SeveralMaxAgesComponent extends WireComponentBase {

}
