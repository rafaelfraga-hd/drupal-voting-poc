<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

/** Grava eventos da Outbox para uma ação de domínio confirmada. */
interface OutboxWriterInterface {
  public function append(string $eventType, string $aggregateType, int $aggregateId, array $payload): string;
}
