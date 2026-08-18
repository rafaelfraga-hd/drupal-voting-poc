<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Theme\Registry;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Monta a página administrativa de uma pergunta e suas opções. */
final class VotingQuestionViewBuilder extends EntityViewBuilder {

  public function __construct(EntityTypeInterface $entity_type, EntityRepositoryInterface $entity_repository, LanguageManagerInterface $language_manager, Registry $theme_registry, EntityDisplayRepositoryInterface $entity_display_repository, private readonly EntityTypeManagerInterface $entityManager, private readonly DateFormatterInterface $dateFormatter) {
    parent::__construct($entity_type, $entity_repository, $language_manager, $theme_registry, $entity_display_repository);
  }

  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity.repository'),
      $container->get('language_manager'),
      $container->get('theme.registry'),
      $container->get('entity_display.repository'),
      $container->get('entity_type.manager'),
      $container->get('date.formatter'),
    );
  }

  public function view(EntityInterface $entity, $view_mode = 'full', $langcode = NULL) {
    $build = parent::view($entity, $view_mode, $langcode);
    $option_storage = $this->entityManager->getStorage('voting_option');
    $option_ids = $option_storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('question_id', $entity->id())
      ->sort('weight')
      ->sort('id')
      ->execute();
    $options = $option_storage->loadMultiple($option_ids);

    $created = (int) $entity->get('created')->value;
    $changed = (int) $entity->get('changed')->value;
    $build['voting_question_details'] = [
      '#theme' => 'table',
      '#caption' => $this->t('Question details'),
      '#rows' => [
        [$this->t('Description'), (string) $entity->get('description')->value ?: $this->t('-')],
        [$this->t('Status'), (bool) $entity->get('status')->value ? $this->t('Active') : $this->t('Inactive')],
        [$this->t('Show results'), (bool) $entity->get('show_results')->value ? $this->t('Yes') : $this->t('No')],
        [$this->t('Created'), $created ? $this->dateFormatter->format($created, 'short') : $this->t('-')],
        [$this->t('Changed'), $changed ? $this->dateFormatter->format($changed, 'short') : $this->t('-')],
      ],
    ];
    $build['voting_question_actions'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Actions'),
      '#items' => [
        Link::fromTextAndUrl($this->t('Edit question'), $entity->toUrl('edit-form'))->toRenderable(),
        Link::fromTextAndUrl($this->t('Add option'), Url::fromRoute('voting.options_add', [], ['query' => ['question_id' => $entity->id()]]))->toRenderable(),
        Link::fromTextAndUrl($this->t('View public voting'), Url::fromRoute('voting.front.question', ['voting_question' => $entity->id()]))->toRenderable(),
      ],
      '#attributes' => ['class' => ['voting-question-actions']],
    ];

    $rows = [];
    foreach ($options as $option) {
      $description = (string) $option->get('description')->value;
      $rows[] = [
        ['data' => $option->toLink()->toRenderable()],
        $description === '' ? $this->t('-') : Unicode::truncate($description, 120, TRUE, TRUE),
        (bool) $option->get('status')->value ? $this->t('Active') : $this->t('Inactive'),
        (int) $option->get('weight')->value,
        ['data' => $option->access('update') ? $option->toLink($this->t('Edit'), 'edit-form')->toRenderable() : $this->t('-')],
      ];
    }
    $build['voting_question_options'] = [
      '#theme' => 'table',
      '#caption' => $this->t('Options'),
      '#header' => [$this->t('Option'), $this->t('Description'), $this->t('Status'), $this->t('Weight'), $this->t('Operations')],
      '#rows' => $rows,
      '#empty' => $this->t('No options registered for this question.'),
    ];

    $cacheability = new CacheableMetadata();
    $cacheability->addCacheableDependency($entity);
    $cacheability->addCacheTags($this->entityManager->getDefinition('voting_option')->getListCacheTags());
    $cacheability->addCacheContexts(['user.permissions']);
    foreach ($options as $option) {
      $cacheability->addCacheableDependency($option);
    }
    $cacheability->applyTo($build);
    return $build;
  }

}
