<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

/** Armazena resultados de idempotência sem substituir a regra do voto único. */
interface IdempotencyStoreInterface {
  public function get(string $key): ?array;
  public function save(string $key, array $record): void;
}
