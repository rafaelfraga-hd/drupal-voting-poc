<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Core\Entity\Annotation\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * Immutable fact that a voter selected an option.
 *
 * @ContentEntityType(
 *   id = "voting_vote", label = @Translation("Vote"),
 *   handlers = {"access" = "Drupal\voting\Access\VotingEntityAccessControlHandler"},
 *   base_table = "voting_vote", admin_permission = "administer voting",
 *   entity_keys = {"id" = "id", "uuid" = "uuid"},
 *   indexes = {"voting_vote_option" = {"option_id"}},
 *   unique_keys = {"voting_vote_question_voter" = {"question_id", "voter_key"}}
 * )
 */
final class Vote extends ContentEntityBase {
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['question_id'] = BaseFieldDefinition::create('entity_reference')->setLabel(t('Question'))->setRequired(TRUE)->setSetting('target_type', 'voting_question');
    $fields['option_id'] = BaseFieldDefinition::create('entity_reference')->setLabel(t('Option'))->setRequired(TRUE)->setSetting('target_type', 'voting_option');
    $fields['uid'] = BaseFieldDefinition::create('entity_reference')->setLabel(t('Voter'))->setSetting('target_type', 'user')->setRequired(FALSE);
    $fields['voter_key'] = BaseFieldDefinition::create('string')->setLabel(t('Voter key'))->setRequired(TRUE)->setSetting('max_length', 128);
    $fields['request_id'] = BaseFieldDefinition::create('string')->setLabel(t('Request ID'))->setRequired(TRUE)->setSetting('max_length', 128);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    return $fields;
  }
}
