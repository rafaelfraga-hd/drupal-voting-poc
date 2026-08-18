<?php

declare(strict_types=1);

namespace Drupal\voting\Entity;

use Drupal\Core\Entity\Annotation\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * Registro append-only de auditoria de negócio e segurança.
 *
 * @ContentEntityType(
 *   id = "voting_audit_ledger", label = @Translation("Voting audit record"),
 *   handlers = {"access" = "Drupal\voting\Access\VotingEntityAccessControlHandler"},
 *   base_table = "voting_audit_ledger", admin_permission = "administer voting",
 *   entity_keys = {"id" = "id", "uuid" = "uuid"},
 *   unique_keys = {"voting_audit_event_id" = {"event_id"}}
 * )
 */
final class AuditLedger extends ContentEntityBase {
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['event_id'] = BaseFieldDefinition::create('string')->setLabel(t('Event ID'))->setRequired(TRUE)->setSetting('max_length', 128);
    $fields['event_type'] = BaseFieldDefinition::create('string')->setLabel(t('Event type'))->setRequired(TRUE)->setSetting('max_length', 64);
    $fields['aggregate_type'] = BaseFieldDefinition::create('string')->setLabel(t('Aggregate type'))->setRequired(TRUE)->setSetting('max_length', 64);
    $fields['aggregate_id'] = BaseFieldDefinition::create('integer')->setLabel(t('Aggregate ID'))->setRequired(TRUE);
    $fields['actor_uid'] = BaseFieldDefinition::create('entity_reference')->setLabel(t('Actor'))->setSetting('target_type', 'user')->setRequired(FALSE);
    $fields['request_id'] = BaseFieldDefinition::create('string')->setLabel(t('Request ID'))->setRequired(TRUE)->setSetting('max_length', 128);
    $fields['payload'] = BaseFieldDefinition::create('string_long')->setLabel(t('Payload'))->setRequired(TRUE);
    $fields['signature'] = BaseFieldDefinition::create('string')->setLabel(t('HMAC signature'))->setRequired(FALSE)->setSetting('max_length', 64);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    return $fields;
  }
}
