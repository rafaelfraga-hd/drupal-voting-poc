<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Core\Entity\Annotation\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * A selectable option for one question.
 *
 * @ContentEntityType(
 *   id = "voting_option", label = @Translation("Voting option"), label_collection = @Translation("Voting options"),
 *   handlers = {"list_builder" = "Drupal\voting\Entity\VotingOptionListBuilder", "form" = {"add" = "Drupal\Core\Entity\ContentEntityForm", "edit" = "Drupal\Core\Entity\ContentEntityForm"}, "route_provider" = {"html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider"}, "access" = "Drupal\voting\Access\VotingEntityAccessControlHandler"},
 *   base_table = "voting_option", admin_permission = "administer voting",
 *   entity_keys = {"id" = "id", "uuid" = "uuid", "label" = "label", "status" = "status"},
 *   links = {"collection" = "/admin/content/voting/options", "add-form" = "/admin/content/voting/options/add", "canonical" = "/admin/content/voting/options/{voting_option}", "edit-form" = "/admin/content/voting/options/{voting_option}/edit"}
 * )
 */
final class VotingOption extends ContentEntityBase {
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['question_id'] = BaseFieldDefinition::create('entity_reference')->setLabel(t('Question'))->setRequired(TRUE)->setSetting('target_type', 'voting_question')->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 0])->setDisplayConfigurable('form', TRUE);
    $fields['label'] = BaseFieldDefinition::create('string')->setLabel(t('Label'))->setRequired(TRUE)->setSetting('max_length', 255)->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 1])->setDisplayConfigurable('form', TRUE);
    $fields['description'] = BaseFieldDefinition::create('string_long')->setLabel(t('Description'))->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 2])->setDisplayConfigurable('form', TRUE);
    $fields['image'] = BaseFieldDefinition::create('image')->setLabel(t('Image'))->setSetting('file_extensions', 'png gif jpg jpeg webp')->setSetting('file_directory', 'voting-options')->setDisplayOptions('form', ['type' => 'image_image', 'weight' => 3])->setDisplayConfigurable('form', TRUE);
    $fields['status'] = BaseFieldDefinition::create('boolean')->setLabel(t('Active'))->setDefaultValue(TRUE)->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 4])->setDisplayConfigurable('form', TRUE);
    $fields['weight'] = BaseFieldDefinition::create('integer')->setLabel(t('Weight'))->setDefaultValue(0)->setDisplayOptions('form', ['type' => 'number', 'weight' => 5])->setDisplayConfigurable('form', TRUE);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    return $fields;
  }
}
