<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Drupal\Core\Cache\CacheBackendInterface;

/** Armazena resultados idempotentes no backend de cache configurado no Drupal. */
final class DrupalCacheIdempotencyStore implements IdempotencyStoreInterface {
  public function __construct(private readonly CacheBackendInterface $cache) {}
  public function get(string $key): ?array {
    $item = $this->cache->get('voting:idempotency:' . hash('sha256', $key));
    return $item && is_array($item->data) ? $item->data : NULL;
  }
  public function save(string $key, array $record): void {
    $this->cache->set('voting:idempotency:' . hash('sha256', $key), $record, time() + 86400);
  }
}
