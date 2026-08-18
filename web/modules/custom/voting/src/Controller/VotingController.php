<?php

declare(strict_types=1);

namespace Drupal\voting\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\voting\Entity\VotingQuestion;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Controla as páginas de votação exibidas no Drupal. */
final class VotingController extends ControllerBase {
  public function __construct(private readonly EntityTypeManagerInterface $entityManager, private readonly Connection $database) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('entity_type.manager'), $container->get('database'));
  }

  /** Lista as perguntas ativas disponíveis para votação. */
  public function listing(): array {
    $ids = $this->entityManager->getStorage('voting_question')->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('id')->execute();
    $questions = $this->entityManager->getStorage('voting_question')->loadMultiple($ids);
    $items = [];
    foreach ($questions as $question) {
      $items[] = Link::fromTextAndUrl($question->label(), Url::fromRoute('voting.front.question', ['voting_question' => $question->id()]))->toRenderable();
    }
    return ['#theme' => 'item_list', '#title' => $this->t('Available voting questions'), '#items' => $items, '#empty' => $this->t('There are no active voting questions.')];
  }

  /** Retorna o título da página de uma pergunta. */
  public function questionTitle(VotingQuestion $voting_question): string {
    return (string) $voting_question->label();
  }

  /** Exibe os resultados no CMS quando a pergunta permite a visualização. */
  public function results(VotingQuestion $voting_question): array {
    if (!(bool) $voting_question->get('show_results')->value) {
      throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    $option_ids = $this->entityManager->getStorage('voting_option')->getQuery()->accessCheck(FALSE)->condition('question_id', $voting_question->id())->condition('status', 1)->sort('weight')->execute();
    $options = $this->entityManager->getStorage('voting_option')->loadMultiple($option_ids);
    $counts = $this->database->select('voting_vote', 'v')->fields('v', ['option_id'])->addExpression('COUNT(*)', 'votes')->condition('question_id', $voting_question->id())->groupBy('option_id')->execute()->fetchAllKeyed();
    $total = 0;
    foreach ($options as $option) {
      $counts[$option->id()] = (int) ($counts[$option->id()] ?? 0);
      $total += $counts[$option->id()];
    }
    $rows = [];
    foreach ($options as $option) {
      $count = $counts[$option->id()];
      $rows[] = [$option->label(), $count, $total ? round(($count * 100) / $total, 2) . '%' : '0%'];
    }
    return ['#theme' => 'table', '#caption' => $this->t('Results for @question (@total vote(s))', ['@question' => $voting_question->label(), '@total' => $total]), '#header' => [$this->t('Option'), $this->t('Votes'), $this->t('Percentage')], '#rows' => $rows, '#cache' => ['max-age' => 0]];
  }
}
