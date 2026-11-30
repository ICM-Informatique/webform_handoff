<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Controls access to handoff records.
 *
 * Records can be viewed with the "view webform handoff records" permission.
 * They are written by the module only: nobody can edit them, and only the
 * administrators of the module can delete them.
 */
final class HandoffAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    return match ($operation) {
      'view' => AccessResult::allowedIfHasPermissions($account, [
        'view webform handoff records',
        'administer webform handoff',
      ], 'OR'),
      'delete' => AccessResult::allowedIfHasPermission($account, 'administer webform handoff'),
      default => AccessResult::forbidden('Handoff records cannot be edited.'),
    };
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account.
   * @param array<mixed> $context
   *   The context.
   * @param string|null $entity_bundle
   *   The bundle.
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::forbidden('Handoff records are created by the module only.');
  }

}
