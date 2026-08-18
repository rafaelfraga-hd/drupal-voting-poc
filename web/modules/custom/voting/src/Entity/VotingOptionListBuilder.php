<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Url;

/** Exibe as opções de votação na área administrativa. */
final class VotingOptionListBuilder extends EntityListBuilder {

  public function buildHeader(): array {
    $header['id'] = $this->t('ID');
    $header['question'] = $this->t('Question');
    $header['option'] = $this->t('Option');
    $header['description'] = $this->t('Description');
    $header['status'] = $this->t('Status');
    $header['weight'] = $this->t('Weight');
    return $header + parent::buildHeader();
  }

  public function render(): array {
    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['voting-list-actions']],
      'add_option' => [
        '#type' => 'link',
        '#title' => $this->t('Add option'),
        '#url' => Url::fromRoute('voting.options_add'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
    ];
    $build['table'] = parent::render();
    return $build;
  }

  public function buildRow(EntityInterface $entity): array {
    $question = $entity->get('question_id')->entity;
    $description = (string) $entity->get('description')->value;
    $row['id'] = $entity->id();
    $row['question'] = $question ? $question->label() : $this->t('-');
    $row['option'] = $entity->toLink();
    $row['description'] = $description === '' ? $this->t('-') : Unicode::truncate($description, 120, TRUE, TRUE);
    $row['status'] = (bool) $entity->get('status')->value ? $this->t('Active') : $this->t('Inactive');
    $row['weight'] = (int) $entity->get('weight')->value;
    return $row + parent::buildRow($entity);
  }

  protected function getEntityListQuery(): QueryInterface {
    return $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort('question_id')
      ->sort('weight')
      ->sort($this->entityType->getKey('id'));
  }

}
