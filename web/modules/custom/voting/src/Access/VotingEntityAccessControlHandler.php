<?php

declare(strict_types=1);

namespace Drupal\voting\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/** Define o acesso às entidades administrativas e internas do módulo. */
final class VotingEntityAccessControlHandler extends EntityAccessControlHandler {
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    if ($account->hasPermission('administer voting')) {
      if (in_array($entity->getEntityTypeId(), ['voting_vote', 'voting_audit_ledger', 'voting_outbox_event'], TRUE) && in_array($operation, ['update', 'delete'], TRUE)) {
        return AccessResult::forbidden('Immutable voting records.');
      }
      return AccessResult::allowed()->cachePerPermissions();
    }
    return AccessResult::neutral()->cachePerPermissions();
  }
}
