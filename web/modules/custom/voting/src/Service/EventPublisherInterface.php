<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

/** Define a publicação de um evento já confirmado na Outbox. */
interface EventPublisherInterface {
  public function publish(array $event): void;
}
