<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Session\AccountInterface;
use Drupal\voting\Entity\VotingQuestion;
use Drupal\voting\Exception\DuplicateVoteException;
use Drupal\voting\Exception\IdempotencyConflictException;
use Drupal\voting\Exception\InvalidVoteException;
use Drupal\voting\Exception\VotingDisabledException;

/** Executa o caso de uso de registro de voto. */
final class VoteService {
  public function __construct(private readonly ConfigFactoryInterface $configFactory, private readonly EntityTypeManagerInterface $entityTypeManager, private readonly Connection $database, private readonly AccountInterface $currentUser, private readonly UuidInterface $uuid, private readonly TimeInterface $time, private readonly OutboxWriterInterface $outbox, private readonly IdempotencyStoreInterface $idempotencyStore) {}

  /** Grava voto e evento da Outbox na mesma transação; a auditoria é posterior. */
  public function castVote(VotingQuestion $question, int $optionId, ?string $requestId = NULL, ?string $idempotencyKey = NULL): array {
    if (!$this->configFactory->get('voting.settings')->get('enabled')) {
      throw new VotingDisabledException('Voting is temporarily unavailable.');
    }
    if (!(bool) $question->get('status')->value) {
      throw new InvalidVoteException('The question is not active.');
    }
    if ($this->currentUser->isAnonymous()) {
      throw new InvalidVoteException('Authenticated voting is required.');
    }
    $option = $this->entityTypeManager->getStorage('voting_option')->load($optionId);
    if ($option === NULL || !(bool) $option->get('status')->value) {
      throw new InvalidVoteException('The voting option is invalid or inactive.');
    }
    if ((int) $option->get('question_id')->target_id !== (int) $question->id()) {
      throw new InvalidVoteException('The option does not belong to this question.');
    }
    $requestId = $this->safeRequestId($requestId);
    $voterKey = 'user:' . $this->currentUser->id();
    $idempotencyKey = $this->safeIdempotencyKey($idempotencyKey);
    $fingerprint = hash('sha256', $question->id() . '|' . $optionId . '|' . $voterKey);
    if ($idempotencyKey !== NULL && ($existing = $this->idempotencyStore->get($voterKey . ':' . $idempotencyKey))) {
      if (($existing['fingerprint'] ?? '') !== $fingerprint) {
        throw new IdempotencyConflictException('Idempotency-Key was already used with a different payload.');
      }
      return $existing['result'];
    }
    try {
      $transaction = $this->database->startTransaction();
      $vote = $this->entityTypeManager->getStorage('voting_vote')->create([
        'question_id' => (int) $question->id(), 'option_id' => $optionId,
        'uid' => (int) $this->currentUser->id(), 'voter_key' => $voterKey,
        'request_id' => $requestId, 'created' => $this->time->getRequestTime(),
      ]);
      $vote->save();
      $payload = ['question_id' => (int) $question->id(), 'option_id' => $optionId, 'voter_key' => $voterKey, 'actor_uid' => (int) $this->currentUser->id(), 'occurred_at' => gmdate(DATE_ATOM, $this->time->getRequestTime()), 'request_id' => $requestId];
      $this->outbox->append('vote.cast', 'voting_vote', (int) $vote->id(), $payload);
      unset($transaction);
    }
    catch (IntegrityConstraintViolationException $exception) {
      throw new DuplicateVoteException('This voter has already voted on this question.', 0, $exception);
    }
    catch (EntityStorageException $exception) {
      // O storage de entidades encapsula a violação de chave única nesta exceção.
      if (str_contains($exception->getMessage(), 'Duplicate entry')) {
        throw new DuplicateVoteException('This voter has already voted on this question.', 0, $exception);
      }
      throw $exception;
    }
    $result = ['question_id' => (int) $question->id(), 'option_id' => $optionId, 'status' => 'accepted', 'request_id' => $requestId];
    if ($idempotencyKey !== NULL) {
      $this->idempotencyStore->save($voterKey . ':' . $idempotencyKey, ['fingerprint' => $fingerprint, 'result' => $result]);
    }
    return $result;
  }

  private function safeRequestId(?string $requestId): string {
    if ($requestId !== NULL && preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $requestId) === 1) {
      return $requestId;
    }
    return $this->uuid->generate();
  }

  private function safeIdempotencyKey(?string $key): ?string {
    if ($key === NULL || $key === '') {
      return NULL;
    }
    if (preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $key) !== 1) {
      throw new InvalidVoteException('Idempotency-Key is invalid.');
    }
    return $key;
  }
}
