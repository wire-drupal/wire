<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Fixtures\Component;

use Drupal\wire\Plugin\Attribute\WireCache;
use Drupal\wire\WireComponentBase;

#[WireCache(tags: ['node_list'], maxAge: 3600)]
#[WireCache(contexts: ['url.query_args'], tags: ['user_list', 'node_list'], maxAge: 60)]
class TwoCacheAttributesComponent extends WireComponentBase {

}
