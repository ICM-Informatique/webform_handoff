<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Deletes the handoff records older than the retention period.
 */
final class HandoffPurger {

  /**
   * The maximum number of records deleted per run.
   */
  public const BATCH_SIZE = 500;

  /**
   * Constructs a HandoffPurger.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Deletes the records older than the retention period.
   *
   * A retention period of 0 days keeps the records forever.
   *
   * @return int
   *   The number of deleted records.
   */
  public function purgeExpired(): int {
    $days = $this->configFactory->get('webform_handoff.settings')->get('retention_days');
    if (!is_int($days) || $days <= 0) {
      return 0;
    }
    $limit = $this->time->getRequestTime() - $days * 86400;
    $storage = $this->entityTypeManager->getStorage('webform_handoff');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('created', $limit, '<')
      ->sort('created')
      ->range(0, self::BATCH_SIZE)
      ->execute();
    if ($ids === []) {
      return 0;
    }
    $storage->delete($storage->loadMultiple($ids));
    return count($ids);
  }

}
