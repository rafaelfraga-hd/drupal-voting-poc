<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Core\Entity\Annotation\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\user\EntityOwnerTrait;

/**
 * A question that accepts votes.
 *
 * @ContentEntityType(
 *   id = "voting_question",
 *   label = @Translation("Voting question"),
 *   label_collection = @Translation("Voting questions"),
 *   handlers = {
 *     "list_builder" = "Drupal\voting\Entity\VotingQuestionListBuilder",
 *     "view_builder" = "Drupal\voting\Entity\VotingQuestionViewBuilder",
 *     "form" = {"add" = "Drupal\Core\Entity\ContentEntityForm", "edit" = "Drupal\Core\Entity\ContentEntityForm"},
 *     "route_provider" = {"html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider"},
 *     "access" = "Drupal\voting\Access\VotingEntityAccessControlHandler"
 *   },
 *   base_table = "voting_question",
 *   admin_permission = "administer voting",
 *   entity_keys = {"id" = "id", "uuid" = "uuid", "label" = "title", "status" = "status", "owner" = "uid"},
 *   links = {"collection" = "/admin/content/voting/questions", "add-form" = "/admin/content/voting/questions/add", "canonical" = "/admin/content/voting/questions/{voting_question}", "edit-form" = "/admin/content/voting/questions/{voting_question}/edit"}
 * )
 */
final class VotingQuestion extends ContentEntityBase {
  use EntityChangedTrait;
  use EntityOwnerTrait;

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['title'] = BaseFieldDefinition::create('string')->setLabel(t('Question'))->setRequired(TRUE)->setSetting('max_length', 255)->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0])->setDisplayConfigurable('form', TRUE);
    $fields['description'] = BaseFieldDefinition::create('string_long')->setLabel(t('Description'))->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 1])->setDisplayConfigurable('form', TRUE);
    $fields['status'] = BaseFieldDefinition::create('boolean')->setLabel(t('Active'))->setDefaultValue(TRUE)->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 2])->setDisplayConfigurable('form', TRUE);
    $fields['show_results'] = BaseFieldDefinition::create('boolean')->setLabel(t('Show results'))->setDefaultValue(FALSE)->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 3])->setDisplayConfigurable('form', TRUE);
    $fields['uid'] = BaseFieldDefinition::create('entity_reference')->setLabel(t('Created by'))->setSetting('target_type', 'user')->setDefaultValueCallback(static::class . '::getDefaultEntityOwner');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }
}
