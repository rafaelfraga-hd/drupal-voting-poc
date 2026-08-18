<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Exibe as perguntas de votação na área administrativa. */
final class VotingQuestionListBuilder extends EntityListBuilder {

  public function __construct(EntityTypeInterface $entity_type, EntityStorageInterface $storage, private readonly DateFormatterInterface $dateFormatter) {
    parent::__construct($entity_type, $storage);
  }

  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static($entity_type, $container->get('entity_type.manager')->getStorage($entity_type->id()), $container->get('date.formatter'));
  }

  public function buildHeader(): array {
    $header['id'] = $this->t('ID');
    $header['question'] = $this->t('Question');
    $header['status'] = $this->t('Status');
    $header['show_results'] = $this->t('Show results');
    $header['created'] = $this->t('Created');
    return $header + parent::buildHeader();
  }

  public function render(): array {
    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['voting-list-actions']],
      'add_question' => [
        '#type' => 'link',
        '#title' => $this->t('Add question'),
        '#url' => Url::fromRoute('voting.questions_add'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
    ];
    $build['table'] = parent::render();
    return $build;
  }

  public function buildRow(EntityInterface $entity): array {
    $row['id'] = $entity->id();
    $row['question'] = $entity->toLink();
    $row['status'] = (bool) $entity->get('status')->value ? $this->t('Active') : $this->t('Inactive');
    $row['show_results'] = (bool) $entity->get('show_results')->value ? $this->t('Yes') : $this->t('No');
    $created = (int) $entity->get('created')->value;
    $row['created'] = $created ? $this->dateFormatter->format($created, 'short') : $this->t('-');
    return $row + parent::buildRow($entity);
  }

}
