<?php

declare(strict_types=1);

namespace Drupal\Tests\voting\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\voting\Exception\DuplicateVoteException;
use Drupal\voting\Exception\IdempotencyConflictException;
use Drupal\voting\Exception\InvalidVoteException;
use Drupal\voting\Exception\VotingDisabledException;
use Drupal\voting\Service\EventPublisherInterface;
use Drupal\voting\Service\OutboxProcessor;
use Drupal\voting\Service\OutboxWriterInterface;
use Drupal\voting\Service\VoteService;

/** Covers persistence and the critical vote transaction business rules. */
final class VoteServiceTest extends KernelTestBase {
  protected static $modules = ['system', 'user', 'voting'];

  protected function setUp(): void {
    putenv('VOTING_AUDIT_HMAC_KEY=kernel-test-key');
    parent::setUp();
    foreach (['user', 'voting_question', 'voting_option', 'voting_vote', 'voting_audit_ledger', 'voting_outbox_event'] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installConfig(['voting']);
    $account = User::create(['name' => 'voter', 'mail' => 'voter@example.test', 'status' => 1]);
    $account->save();
    $this->container->get('current_user')->setAccount($account);
  }

  public function testSuccessfulVoteCreatesOutboxThenAsyncAudit(): void {
    [$question, $option] = $this->questionWithOption();
    $result = $this->container->get('voting.vote')->castVote($question, (int) $option->id(), 'request-test-1');
    self::assertSame('accepted', $result['status']);
    self::assertCount(1, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties(['request_id' => 'request-test-1']));
    self::assertCount(0, $this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties(['event_type' => 'vote.cast', 'request_id' => 'request-test-1']));
    self::assertCount(1, $this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties(['event_type' => 'vote.cast', 'status' => 'pending']));
    self::assertSame(1, $this->container->get('voting.outbox_processor')->processBatch());
    $ledgers = $this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties(['event_type' => 'vote.cast', 'request_id' => 'request-test-1']);
    self::assertCount(1, $ledgers);
    self::assertTrue($this->container->get('voting.audit_ledger')->verify(reset($ledgers)));
  }

  public function testDuplicateAndInvalidRelationshipAreRejectedWithoutExtraArtifacts(): void {
    [$question, $option] = $this->questionWithOption();
    $this->container->get('voting.vote')->castVote($question, (int) $option->id());
    $this->expectException(DuplicateVoteException::class);
    try {
      $this->container->get('voting.vote')->castVote($question, (int) $option->id());
    }
    finally {
      self::assertCount(1, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
      self::assertCount(1, $this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties(['event_type' => 'vote.cast']));
    }
  }

  public function testInvalidRelationshipAndKillSwitchAreRejected(): void {
    [$question] = $this->questionWithOption();
    [, $foreignOption] = $this->questionWithOption();
    try {
      $this->container->get('voting.vote')->castVote($question, (int) $foreignOption->id());
      self::fail('An option from another question must fail.');
    }
    catch (InvalidVoteException) {
      self::assertCount(0, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
    }
    $this->config('voting.settings')->set('enabled', FALSE)->save();
    $this->expectException(VotingDisabledException::class);
    $this->container->get('voting.vote')->castVote($question, (int) $foreignOption->id());
  }

  public function testOutboxProcessorMarksEventsProcessed(): void {
    [$question, $option] = $this->questionWithOption();
    $this->container->get('voting.vote')->castVote($question, (int) $option->id());
    self::assertSame(1, $this->container->get('voting.outbox_processor')->processBatch());
    $events = $this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties(['status' => 'processed']);
    self::assertCount(1, $events);
    self::assertNotEmpty(reset($events)->get('processed_at')->value);
  }

  public function testIdempotencyKeyReturnsTheOriginalResult(): void {
    [$question, $option] = $this->questionWithOption();
    $first = $this->container->get('voting.vote')->castVote($question, (int) $option->id(), NULL, 'idem-1');
    $second = $this->container->get('voting.vote')->castVote($question, (int) $option->id(), NULL, 'idem-1');
    self::assertSame($first, $second);
    self::assertCount(1, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
    self::assertCount(1, $this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties([]));
  }

  public function testIdempotencyKeyRejectsDifferentPayload(): void {
    [$question, $firstOption] = $this->questionWithOption();
    $secondOption = $this->entityTypeManager->getStorage('voting_option')->create(['question_id' => $question->id(), 'label' => 'Other option', 'status' => 1, 'weight' => 1]);
    $secondOption->save();
    $this->container->get('voting.vote')->castVote($question, (int) $firstOption->id(), NULL, 'idem-conflict');
    $this->expectException(IdempotencyConflictException::class);
    try {
      $this->container->get('voting.vote')->castVote($question, (int) $secondOption->id(), NULL, 'idem-conflict');
    }
    finally {
      self::assertCount(1, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
      self::assertCount(1, $this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties([]));
    }
  }

  public function testVoteRollsBackWhenOutboxWriteFails(): void {
    [$question, $option] = $this->questionWithOption();
    $failingWriter = new class implements OutboxWriterInterface {
      public function append(string $eventType, string $aggregateType, int $aggregateId, array $payload): string {
        throw new \RuntimeException('Outbox unavailable.');
      }
    };
    $service = new VoteService($this->container->get('config.factory'), $this->entityTypeManager, $this->container->get('database'), $this->container->get('current_user'), $this->container->get('uuid'), $this->container->get('datetime.time'), $failingWriter, $this->container->get('voting.idempotency_store'));
    try {
      $service->castVote($question, (int) $option->id());
      self::fail('Outbox failure must abort the transaction.');
    }
    catch (\RuntimeException) {
      self::assertCount(0, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
      self::assertCount(0, $this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties([]));
      self::assertCount(0, $this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties([]));
    }
  }

  public function testConsumerFailureKeepsCommittedVoteAndRetries(): void {
    [$question, $option] = $this->questionWithOption();
    $this->container->get('voting.vote')->castVote($question, (int) $option->id());
    $unavailablePublisher = new class implements EventPublisherInterface {
      public function publish(array $event): void {
        throw new \RuntimeException('Consumer unavailable.');
      }
    };
    $processor = new OutboxProcessor($this->entityTypeManager, $this->container->get('database'), $this->container->get('datetime.time'), $unavailablePublisher, $this->container->get('logger.channel.voting'));
    self::assertSame(0, $processor->processBatch());
    $event = reset($this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties([]));
    self::assertSame('pending', $event->get('status')->value);
    self::assertSame('1', $event->get('attempts')->value);
    self::assertCount(1, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
    self::assertCount(0, $this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties([]));
    $this->container->get('database')->update('voting_outbox_event')->fields(['available_at' => $this->container->get('datetime.time')->getRequestTime()])->condition('id', $event->id())->execute();
    self::assertSame(1, $this->container->get('voting.outbox_processor')->processBatch());
    self::assertCount(1, $this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties([]));
  }

  public function testMissingHmacKeyKeepsVoteAndRetriesOutbox(): void {
    [$question, $option] = $this->questionWithOption();
    $this->container->get('voting.vote')->castVote($question, (int) $option->id());
    putenv('VOTING_AUDIT_HMAC_KEY');
    try {
      self::assertSame(0, $this->container->get('voting.outbox_processor')->processBatch());
      $event = reset($this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties([]));
      self::assertSame('pending', $event->get('status')->value);
      self::assertSame('1', $event->get('attempts')->value);
      self::assertCount(1, $this->entityTypeManager->getStorage('voting_vote')->loadByProperties([]));
    }
    finally {
      putenv('VOTING_AUDIT_HMAC_KEY=kernel-test-key');
    }
  }

  public function testAuditConsumerIsIdempotentOnRedelivery(): void {
    $event = ['event_id' => 'redelivery-event-1', 'event_type' => 'vote.cast', 'aggregate_type' => 'voting_vote', 'aggregate_id' => 1, 'request_id' => 'request-redelivery', 'actor_uid' => (int) $this->container->get('current_user')->id()];
    $consumer = $this->container->get('voting.audit_consumer');
    $consumer->consume($event);
    $consumer->consume($event);
    $ledgers = $this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties(['event_id' => 'redelivery-event-1']);
    self::assertCount(1, $ledgers);
    self::assertTrue($this->container->get('voting.audit_ledger')->verify(reset($ledgers)));
  }

  public function testAuditVerificationDetectsPayloadAndMetadataTampering(): void {
    $event = ['event_id' => 'integrity-event-1', 'event_type' => 'vote.cast', 'aggregate_type' => 'voting_vote', 'aggregate_id' => 1, 'request_id' => 'request-integrity', 'actor_uid' => (int) $this->container->get('current_user')->id(), 'choice' => ['option_id' => 1]];
    $service = $this->container->get('voting.audit_ledger');
    $service->appendFromEvent($event);
    $storage = $this->entityTypeManager->getStorage('voting_audit_ledger');
    $ledger = reset($storage->loadByProperties(['event_id' => 'integrity-event-1']));
    self::assertTrue($service->verify($ledger));

    $database = $this->container->get('database');
    $database->update('voting_audit_ledger')->fields(['payload' => json_encode(['event_id' => 'integrity-event-1', 'changed' => TRUE], JSON_THROW_ON_ERROR)])->condition('id', $ledger->id())->execute();
    $storage->resetCache([$ledger->id()]);
    self::assertFalse($service->verify($storage->load($ledger->id())));

    $database->update('voting_audit_ledger')->fields(['payload' => $ledger->get('payload')->value, 'aggregate_id' => 999])->condition('id', $ledger->id())->execute();
    $storage->resetCache([$ledger->id()]);
    self::assertFalse($service->verify($storage->load($ledger->id())));
  }

  public function testAuditSignatureCannotBeValidatedWithAnotherKey(): void {
    $event = ['event_id' => 'integrity-event-2', 'event_type' => 'vote.cast', 'aggregate_type' => 'voting_vote', 'aggregate_id' => 2, 'request_id' => 'request-integrity-2'];
    $service = $this->container->get('voting.audit_ledger');
    $service->appendFromEvent($event);
    $ledger = reset($this->entityTypeManager->getStorage('voting_audit_ledger')->loadByProperties(['event_id' => 'integrity-event-2']));
    $payload = json_decode((string) $ledger->get('payload')->value, TRUE, 512, JSON_THROW_ON_ERROR);
    $envelope = ['event_id' => (string) $ledger->get('event_id')->value, 'event_type' => (string) $ledger->get('event_type')->value, 'aggregate_type' => (string) $ledger->get('aggregate_type')->value, 'aggregate_id' => (int) $ledger->get('aggregate_id')->value, 'actor_uid' => $ledger->get('actor_uid')->isEmpty() ? NULL : (int) $ledger->get('actor_uid')->target_id, 'request_id' => (string) $ledger->get('request_id')->value, 'occurred_at' => (string) $payload['occurred_at'], 'created' => (int) $ledger->get('created')->value, 'payload' => $payload];
    $otherKey = new \Drupal\voting\Service\AuditIntegrityService('another-test-key');
    self::assertFalse($otherKey->verify($envelope, (string) $ledger->get('signature')->value));
  }

  public function testOutboxClaimAllowsOnlyOneWorkerAndRecoversStaleLocks(): void {
    [$question, $option] = $this->questionWithOption();
    $this->container->get('voting.vote')->castVote($question, (int) $option->id());
    $event = reset($this->entityTypeManager->getStorage('voting_outbox_event')->loadByProperties([]));
    $database = $this->container->get('database');
    $now = $this->container->get('datetime.time')->getRequestTime();
    $firstClaim = $database->update('voting_outbox_event')->fields(['status' => 'processing', 'lock_id' => 'worker-a', 'locked_at' => $now])->condition('id', $event->id())->condition('status', 'pending')->execute();
    $secondClaim = $database->update('voting_outbox_event')->fields(['status' => 'processing', 'lock_id' => 'worker-b', 'locked_at' => $now])->condition('id', $event->id())->condition('status', 'pending')->execute();
    self::assertSame(1, $firstClaim);
    self::assertSame(0, $secondClaim);
    $database->update('voting_outbox_event')->fields(['locked_at' => $now - 301])->condition('id', $event->id())->execute();
    self::assertSame(1, $this->container->get('voting.outbox_processor')->processBatch());
    $event = $this->entityTypeManager->getStorage('voting_outbox_event')->load($event->id());
    self::assertSame('processed', $event->get('status')->value);
  }

  public function testCmsResultsAggregateVotesAndPercentages(): void {
    [$question, $optionA] = $this->questionWithOption();
    $optionB = $this->entityTypeManager->getStorage('voting_option')->create(['question_id' => $question->id(), 'label' => 'Option B', 'status' => 1, 'weight' => 1]);
    $optionB->save();
    foreach (array_merge(array_fill(0, 3, (int) $optionA->id()), array_fill(0, 2, (int) $optionB->id())) as $index => $optionId) {
      $this->entityTypeManager->getStorage('voting_vote')->create(['question_id' => $question->id(), 'option_id' => $optionId, 'uid' => $this->container->get('current_user')->id(), 'voter_key' => 'result-user-' . $index, 'request_id' => 'result-request-' . $index, 'created' => $this->container->get('datetime.time')->getRequestTime()])->save();
    }
    $controller = new \Drupal\voting\Controller\VotingController($this->entityTypeManager, $this->container->get('database'), $this->container->get('current_user'));
    $build = $controller->results($question);
    self::assertSame(3, $build['#rows'][0][1]);
    self::assertSame('60%', $build['#rows'][0][2]);
    self::assertSame(2, $build['#rows'][1][1]);
    self::assertSame('40%', $build['#rows'][1][2]);
  }

  /** Creates a fully active question and option. */
  private function questionWithOption(): array {
    $question = $this->entityTypeManager->getStorage('voting_question')->create(['title' => 'Question', 'status' => 1, 'show_results' => 1, 'uid' => $this->container->get('current_user')->id()]);
    $question->save();
    $option = $this->entityTypeManager->getStorage('voting_option')->create(['question_id' => $question->id(), 'label' => 'Option', 'status' => 1, 'weight' => 0]);
    $option->save();
    return [$question, $option];
  }
}
