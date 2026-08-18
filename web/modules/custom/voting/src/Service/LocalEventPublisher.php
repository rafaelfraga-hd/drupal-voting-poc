<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Psr\Log\LoggerInterface;

/** Publica o evento para o consumidor local configurado no módulo. */
final class LocalEventPublisher implements EventPublisherInterface {
  public function __construct(private readonly AuditEventConsumer $auditConsumer, private readonly LoggerInterface $logger) {}
  public function publish(array $event): void {
    $this->logger->info('Published voting outbox event {event_id}: {event_type}', ['event_id' => $event['event_id'], 'event_type' => $event['event_type']]);
    $this->auditConsumer->consume($event);
  }
}
