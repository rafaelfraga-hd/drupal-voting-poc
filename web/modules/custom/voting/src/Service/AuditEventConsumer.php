<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

/** Consome eventos de voto e os registra no histórico de auditoria. */
final class AuditEventConsumer {
  public function __construct(private readonly AuditLedgerService $auditLedger) {}
  public function consume(array $event): void {
    $this->auditLedger->appendFromEvent($event);
  }
}
