<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/** Cria eventos para processamento posterior, sem publicar durante o voto. */
final class OutboxService implements OutboxWriterInterface {
  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager, private readonly TimeInterface $time, private readonly UuidInterface $uuid) {}

  /** Salva um evento pendente e devolve seu UUID. */
  public function append(string $eventType, string $aggregateType, int $aggregateId, array $payload): string {
    $eventId = $this->uuid->generate();
    $payload += ['event_type' => $eventType, 'aggregate_type' => $aggregateType, 'aggregate_id' => $aggregateId];
    $payload['event_id'] = $eventId;
    $this->entityTypeManager->getStorage('voting_outbox_event')->create([
      'uuid' => $eventId,
      'event_type' => $eventType,
      'aggregate_type' => $aggregateType,
      'aggregate_id' => $aggregateId,
      'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
      'status' => 'pending',
      'attempts' => 0,
      'available_at' => $this->time->getRequestTime(),
      'created' => $this->time->getRequestTime(),
    ])->save();
    return $eventId;
  }
}
