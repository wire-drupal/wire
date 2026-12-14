<?php

namespace Drupal\wire;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Cache\Cache;

trait CacheTrait {

  /**
   * Cache storage.
   */
  protected array $cache = [];

  private function setCache(string $type, string|array $value): void {
    if (\is_array($value) && $type === 'tags') {
      $this->cache[$type] = Cache::mergeTags($this->cache[$type] ?? [], $value);
      return;
    }

    if (\is_array($value) && $type === 'contexts') {
      $this->cache[$type] = Cache::mergeContexts($this->cache[$type] ?? [], $value);
      return;
    }

    if (!\is_array($value) && $type === 'max-age') {
      $value = (int) $value;
      $this->cache[$type] = isset($this->cache[$type])
        ? Cache::mergeMaxAges((int) $this->cache[$type], $value)
        : $value;
    }
  }

  public function getCache(): array {
    return $this->cache;
  }

  public function mergeCache(array $cache): void {
    $this->cache = NestedArray::mergeDeep($this->cache, $cache);
  }

}
