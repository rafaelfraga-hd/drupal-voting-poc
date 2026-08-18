<?php

declare(strict_types=1);

namespace Drupal\voting\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\voting\Entity\VotingQuestion;
use Drupal\voting\Exception\DuplicateVoteException;
use Drupal\voting\Exception\IdempotencyConflictException;
use Drupal\voting\Exception\InvalidVoteException;
use Drupal\voting\Exception\VotingDisabledException;
use Drupal\voting\Service\VoteService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/** Controlador dos endpoints JSON do sistema de votação. */
final class VotingApiController extends ControllerBase {
  public function __construct(private readonly EntityTypeManagerInterface $entityManager, private readonly VoteService $voteService, private readonly FileUrlGeneratorInterface $fileUrlGenerator, private readonly Connection $database) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('entity_type.manager'), $container->get('voting.vote'), $container->get('file_url_generator'), $container->get('database'));
  }

  public function questions(): JsonResponse {
    $ids = $this->entityManager->getStorage('voting_question')->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('id')->execute();
    return new JsonResponse(['data' => array_values(array_map(fn ($question) => $this->questionData($question), $this->entityManager->getStorage('voting_question')->loadMultiple($ids)))]);
  }

  public function question(VotingQuestion $voting_question): JsonResponse {
    if (!(bool) $voting_question->get('status')->value) {
      return $this->error('Question not found.', 404);
    }
    return new JsonResponse(['data' => $this->questionData($voting_question)]);
  }

  public function castVote(Request $request, VotingQuestion $voting_question): JsonResponse {
    try {
      $data = json_decode($request->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return $this->error('Malformed JSON request body.', 400);
    }
    if (!is_array($data) || !isset($data['option_id']) || filter_var($data['option_id'], FILTER_VALIDATE_INT) === FALSE || (int) $data['option_id'] < 1) {
      return $this->error('option_id must be a positive integer.', 400);
    }
    try {
      $result = $this->voteService->castVote($voting_question, (int) $data['option_id'], $request->headers->get('X-Request-ID'), $request->headers->get('Idempotency-Key'));
      return new JsonResponse(['data' => $result], 201, ['X-Request-ID' => $result['request_id']]);
    }
    catch (VotingDisabledException $exception) {
      return $this->error($exception->getMessage(), 503);
    }
    catch (DuplicateVoteException $exception) {
      return $this->error($exception->getMessage(), 409);
    }
    catch (IdempotencyConflictException $exception) {
      return $this->error($exception->getMessage(), 409);
    }
    catch (InvalidVoteException $exception) {
      return $this->error($exception->getMessage(), 422);
    }
  }

  public function results(VotingQuestion $voting_question): JsonResponse {
    if (!(bool) $voting_question->get('show_results')->value) {
      return $this->error('Results are not available for this question.', 403);
    }
    $options = $this->activeOptions($voting_question);
    $counts = $this->database->select('voting_vote', 'v')->fields('v', ['option_id'])->addExpression('COUNT(*)', 'votes')->condition('question_id', $voting_question->id())->groupBy('option_id')->execute()->fetchAllKeyed();
    $resultOptions = [];
    $total = 0;
    foreach ($options as $option) {
      $count = (int) ($counts[$option->id()] ?? 0);
      $total += $count;
      $resultOptions[] = ['id' => (int) $option->id(), 'label' => (string) $option->label(), 'votes' => $count];
    }
    foreach ($resultOptions as &$option) {
      $option['percentage'] = $total === 0 ? 0.0 : round(($option['votes'] * 100) / $total, 2);
    }
    return new JsonResponse(['data' => ['question_id' => (int) $voting_question->id(), 'total_votes' => $total, 'options' => $resultOptions]]);
  }

  private function questionData(VotingQuestion $question): array {
    return ['id' => (int) $question->id(), 'title' => (string) $question->label(), 'description' => (string) $question->get('description')->value, 'options' => array_map(fn ($option) => $this->optionData($option), $this->activeOptions($question))];
  }

  private function activeOptions(VotingQuestion $question): array {
    $ids = $this->entityManager->getStorage('voting_option')->getQuery()->accessCheck(FALSE)->condition('question_id', $question->id())->condition('status', 1)->sort('weight')->sort('id')->execute();
    return array_values($this->entityManager->getStorage('voting_option')->loadMultiple($ids));
  }

  /** Converte uma opção para o contrato público da API. */
  private function optionData(object $option): array {
    $image = NULL;
    if (!$option->get('image')->isEmpty() && ($file = $option->get('image')->entity)) {
      $image = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
    }
    return ['id' => (int) $option->id(), 'title' => (string) $option->label(), 'description' => (string) $option->get('description')->value, 'image_url' => $image];
  }

  private function error(string $message, int $status): JsonResponse {
    return new JsonResponse(['error' => ['message' => $message]], $status);
  }
}
