<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Core\Entity\Annotation\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * An event committed with the business transaction for later publication.
 *
 * @ContentEntityType(
 *   id = "voting_outbox_event", label = @Translation("Voting outbox event"),
 *   handlers = {"access" = "Drupal\voting\Access\VotingEntityAccessControlHandler"},
 *   base_table = "voting_outbox_event", admin_permission = "administer voting",
 *   entity_keys = {"id" = "id", "uuid" = "uuid"},
 *   indexes = {"voting_outbox_available" = {"status", "available_at"}}
 * )
 */
final class OutboxEvent extends ContentEntityBase {
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['event_type'] = BaseFieldDefinition::create('string')->setLabel(t('Event type'))->setRequired(TRUE)->setSetting('max_length', 64);
    $fields['aggregate_type'] = BaseFieldDefinition::create('string')->setLabel(t('Aggregate type'))->setRequired(TRUE)->setSetting('max_length', 64);
    $fields['aggregate_id'] = BaseFieldDefinition::create('integer')->setLabel(t('Aggregate ID'))->setRequired(TRUE);
    $fields['payload'] = BaseFieldDefinition::create('string_long')->setLabel(t('Payload'))->setRequired(TRUE);
    $fields['status'] = BaseFieldDefinition::create('list_string')->setLabel(t('Status'))->setRequired(TRUE)->setSetting('allowed_values', ['pending' => 'Pending', 'processing' => 'Processing', 'processed' => 'Processed', 'failed' => 'Failed'])->setDefaultValue('pending');
    $fields['attempts'] = BaseFieldDefinition::create('integer')->setLabel(t('Attempts'))->setDefaultValue(0);
    $fields['available_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Available at'))->setRequired(TRUE);
    $fields['processed_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Processed at'))->setRequired(FALSE);
    $fields['last_error'] = BaseFieldDefinition::create('string_long')->setLabel(t('Last error'))->setRequired(FALSE);
    $fields['lock_id'] = BaseFieldDefinition::create('string')->setLabel(t('Lock ID'))->setRequired(FALSE)->setSetting('max_length', 128);
    $fields['locked_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Locked at'))->setRequired(FALSE);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    return $fields;
  }
}
