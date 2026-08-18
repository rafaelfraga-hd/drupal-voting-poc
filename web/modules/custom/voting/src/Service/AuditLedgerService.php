<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Session\AccountInterface;

/** Registra eventos no histórico de auditoria do módulo. */
final class AuditLedgerService {
  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager, private readonly AccountInterface $currentUser, private readonly TimeInterface $time) {}

  /** Registra uma ação administrativa que não veio da Outbox. */
  public function append(string $eventType, string $aggregateType, int $aggregateId, string $requestId, array $payload, ?int $actorUid = NULL): void {
    $payload['event_id'] ??= 'audit-' . hash('sha256', $eventType . '|' . $aggregateType . '|' . $aggregateId . '|' . $requestId);
    $this->appendFromEvent($payload + ['event_type' => $eventType, 'aggregate_type' => $aggregateType, 'aggregate_id' => $aggregateId, 'request_id' => $requestId, 'actor_uid' => $actorUid]);
  }

  /** Grava o evento uma única vez; reentregas do mesmo ID são ignoradas. */
  public function appendFromEvent(array $event): void {
    $eventId = (string) ($event['event_id'] ?? '');
    if ($eventId === '') {
      throw new \InvalidArgumentException('An audit event requires event_id.');
    }
    if ($this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties(['event_id' => $eventId])) {
      return;
    }
    $actorUid = isset($event['actor_uid']) ? (int) $event['actor_uid'] : ($this->currentUser->isAnonymous() ? NULL : (int) $this->currentUser->id());
    $actorUid ??= $this->currentUser->isAnonymous() ? NULL : (int) $this->currentUser->id();
    $values = ['event_id' => $eventId, 'event_type' => (string) $event['event_type'], 'aggregate_type' => (string) $event['aggregate_type'], 'aggregate_id' => (int) $event['aggregate_id'], 'request_id' => (string) $event['request_id'], 'payload' => json_encode($event, JSON_THROW_ON_ERROR), 'created' => $this->time->getRequestTime()];
    if ($actorUid !== NULL) {
      $values['actor_uid'] = $actorUid;
    }
    try {
      $this->entityTypeManager->getStorage('voting_audit_ledger')->create($values)->save();
    }
    catch (EntityStorageException $exception) {
      // Outra entrega pode gravar o evento entre a consulta e o insert.
      // A chave única transforma esse caso em uma reentrega sem efeito.
      if (!str_contains($exception->getMessage(), 'Duplicate entry')) {
        throw $exception;
      }
    }
  }
}
