<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Psr\Log\LoggerInterface;

/** Processa eventos pendentes com claim atômico e tentativas limitadas. */
final class OutboxProcessor {
  private const MAX_ATTEMPTS = 5;
  private const RETRY_DELAYS = [30, 120, 600, 600];
  private const LOCK_TIMEOUT = 300;

  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager, private readonly Connection $database, private readonly TimeInterface $time, private readonly EventPublisherInterface $publisher, private readonly LoggerInterface $logger) {}

  /** Processa até $limit eventos; um evento com lock não é processado por outro worker. */
  public function processBatch(int $limit = 25): int {
    $now = $this->time->getRequestTime();
    // Libera eventos cujo worker não concluiu o processamento dentro do prazo.
    $this->database->update('voting_outbox_event')->fields(['status' => 'pending', 'lock_id' => NULL, 'locked_at' => NULL])->condition('status', 'processing')->condition('locked_at', $now - self::LOCK_TIMEOUT, '<')->execute();
    $ids = $this->entityTypeManager->getStorage('voting_outbox_event')->getQuery()->accessCheck(FALSE)->condition('status', 'pending')->condition('available_at', $now, '<=')->sort('id')->range(0, $limit)->execute();
    $processed = 0;
    foreach ($ids as $id) {
      $lockId = bin2hex(random_bytes(16));
      $claimed = $this->database->update('voting_outbox_event')->fields(['status' => 'processing', 'lock_id' => $lockId, 'locked_at' => $now])->condition('id', $id)->condition('status', 'pending')->condition('available_at', $now, '<=')->execute();
      if ($claimed !== 1) {
        continue;
      }
      $event = $this->entityTypeManager->getStorage('voting_outbox_event')->load($id);
      if ($event === NULL) {
        continue;
      }
      try {
        $payload = json_decode((string) $event->get('payload')->value, TRUE, 512, JSON_THROW_ON_ERROR);
        $this->publisher->publish($payload);
        $this->database->update('voting_outbox_event')->fields(['status' => 'processed', 'processed_at' => $now, 'lock_id' => NULL, 'locked_at' => NULL])->condition('id', $id)->condition('status', 'processing')->condition('lock_id', $lockId)->execute();
        ++$processed;
      }
      catch (\Throwable $exception) {
        $attempts = (int) $event->get('attempts')->value + 1;
        $error = substr(preg_replace('/[\r\n\t]+/', ' ', $exception->getMessage()) ?? 'Publication failed.', 0, 500);
        $fields = ['attempts' => $attempts, 'last_error' => $error, 'lock_id' => NULL, 'locked_at' => NULL];
        if ($attempts >= self::MAX_ATTEMPTS) {
          $fields['status'] = 'failed';
          $this->logger->error('Voting outbox event {id} permanently failed after {attempts} attempts.', ['id' => $id, 'attempts' => $attempts]);
        }
        else {
          $fields['status'] = 'pending';
          $fields['available_at'] = $now + self::RETRY_DELAYS[$attempts - 1];
        }
        $this->database->update('voting_outbox_event')->fields($fields)->condition('id', $id)->condition('status', 'processing')->condition('lock_id', $lockId)->execute();
      }
    }
    return $processed;
  }
}
