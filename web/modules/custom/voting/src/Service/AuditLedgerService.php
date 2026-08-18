<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\voting\Entity\AuditLedger;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Session\AccountInterface;

/** Registra eventos no histórico de auditoria do módulo. */
final class AuditLedgerService {
  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager, private readonly AccountInterface $currentUser, private readonly TimeInterface $time, private readonly AuditIntegrityService $integrity) {}

  /** Registra uma ação administrativa que não veio da Outbox. */
  public function append(string $eventType, string $aggregateType, int $aggregateId, string $requestId, array $payload, ?int $actorUid = NULL): void {
    $payload['event_id'] ??= 'audit-' . hash('sha256', $eventType . '|' . $aggregateType . '|' . $aggregateId . '|' . $requestId);
    $this->appendFromEvent(array_replace($payload, ['event_type' => $eventType, 'aggregate_type' => $aggregateType, 'aggregate_id' => $aggregateId, 'request_id' => $requestId, 'actor_uid' => $actorUid]));
  }

  /** Grava o evento uma única vez; reentregas do mesmo ID são ignoradas. */
  public function appendFromEvent(array $event): void {
    $eventId = (string) ($event['event_id'] ?? '');
    if ($eventId === '') {
      throw new \InvalidArgumentException('Um evento de auditoria requer event_id.');
    }
    if ($this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties(['event_id' => $eventId])) {
      return;
    }
    foreach (['event_type', 'aggregate_type', 'aggregate_id', 'request_id'] as $field) {
      if (!array_key_exists($field, $event)) {
        throw new \InvalidArgumentException(sprintf('Um evento de auditoria requer %s.', $field));
      }
    }
    $created = $this->time->getRequestTime();
    $event['occurred_at'] ??= gmdate('c', $created);
    $actorUid = isset($event['actor_uid']) ? (int) $event['actor_uid'] : ($this->currentUser->isAnonymous() ? NULL : (int) $this->currentUser->id());
    $actorUid ??= $this->currentUser->isAnonymous() ? NULL : (int) $this->currentUser->id();
    $values = ['event_id' => $eventId, 'event_type' => (string) $event['event_type'], 'aggregate_type' => (string) $event['aggregate_type'], 'aggregate_id' => (int) $event['aggregate_id'], 'request_id' => (string) $event['request_id'], 'payload' => json_encode($event, JSON_THROW_ON_ERROR), 'created' => $created];
    if ($actorUid !== NULL) {
      $values['actor_uid'] = $actorUid;
    }
    $values['signature'] = $this->integrity->sign($this->envelope($event, $values, $actorUid));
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

  /** Verifica a assinatura de um registro já persistido. */
  public function verify(AuditLedger $ledger): bool {
    try {
      $payload = json_decode((string) $ledger->get('payload')->value, TRUE, 512, JSON_THROW_ON_ERROR);
      if (!is_array($payload)) {
        return FALSE;
      }
      $actorUid = $ledger->get('actor_uid')->isEmpty() ? NULL : (int) $ledger->get('actor_uid')->target_id;
      $values = [
        'event_id' => (string) $ledger->get('event_id')->value,
        'event_type' => (string) $ledger->get('event_type')->value,
        'aggregate_type' => (string) $ledger->get('aggregate_type')->value,
        'aggregate_id' => (int) $ledger->get('aggregate_id')->value,
        'request_id' => (string) $ledger->get('request_id')->value,
        'created' => (int) $ledger->get('created')->value,
      ];
      return $this->integrity->verify($this->envelope($payload, $values, $actorUid), (string) $ledger->get('signature')->value);
    }
    catch (\JsonException) {
      return FALSE;
    }
  }

  /** Monta os dados cobertos pela assinatura, antes de salvar ou verificar. */
  private function envelope(array $payload, array $values, ?int $actorUid): array {
    return [
      'event_id' => $values['event_id'],
      'event_type' => $values['event_type'],
      'aggregate_type' => $values['aggregate_type'],
      'aggregate_id' => $values['aggregate_id'],
      'actor_uid' => $actorUid,
      'request_id' => $values['request_id'],
      'occurred_at' => (string) ($payload['occurred_at'] ?? ''),
      'created' => $values['created'],
      'payload' => $payload,
    ];
  }
}
