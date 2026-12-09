<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\webform_handoff\Entity\Handoff;
use Psr\Log\LoggerInterface;

/**
 * Sends the alert about a failed handoff to the site owner.
 *
 * The alert contains no personal data: the reference, the webform, the date
 * and the nature of the failure. It is attempted at once and retried by cron
 * until it is sent, since it goes through the same mail backend as the email
 * that failed.
 */
final class AlertSender {

  /**
   * The state key of the alert recipients.
   */
  public const STATE_RECIPIENTS = 'webform_handoff.alert_recipients';

  /**
   * The maximum number of pending alerts retried per cron run.
   */
  public const BATCH_SIZE = 50;

  /**
   * Constructs an AlertSender.
   *
   * @param \Drupal\webform_handoff\HandoffMailer $mailer
   *   The mailer.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly HandoffMailer $mailer,
    private readonly StateInterface $state,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Attempts to send the alert of a record and updates the record.
   *
   * @param \Drupal\webform_handoff\Entity\Handoff $record
   *   The record, whose alert must be pending.
   *
   * @return bool
   *   TRUE when the alert was sent.
   */
  public function send(Handoff $record): bool {
    if ($record->get('alert_status')->value !== Handoff::ALERT_PENDING) {
      return FALSE;
    }
    $now = $this->time->getCurrentTime();
    $attempts = $record->get('alert_attempts')->value;
    $record->set('alert_attempts', (is_numeric($attempts) ? (int) $attempts : 0) + 1);
    $record->set('alert_last_attempt', $now);

    $recipients = $this->getRecipients();
    $sent = FALSE;
    if ($recipients === '') {
      $this->logger->error('The alert for the submission @reference could not be sent: no alert recipient is configured.', ['@reference' => $record->getReference()]);
    }
    else {
      $created = $record->get('created')->value;
      $webform = $record->get('webform')->value;
      $sent = $this->mailer->sendAlert($recipients, $this->languageManager->getDefaultLanguage()->getId(), [
        'reference' => $record->getReference(),
        'webform' => is_string($webform) ? $webform : '',
        'date' => $this->dateFormatter->format(is_numeric($created) ? (int) $created : $now, 'long'),
        'nature' => $record->get('recipient_status')->value === 'not_sent' ? 'not_sent' : 'failed',
      ]);
      if (!$sent) {
        $this->logger->error('The alert for the submission @reference could not be sent; it will be retried.', ['@reference' => $record->getReference()]);
      }
    }
    if ($sent) {
      $record->set('alert_status', Handoff::ALERT_SENT);
      $record->set('alert_sent', $now);
      $this->logger->info('The alert for the submission @reference was sent.', ['@reference' => $record->getReference()]);
    }
    $record->save();
    return $sent;
  }

  /**
   * Retries the pending alerts.
   *
   * @return int
   *   The number of alerts sent.
   */
  public function retryPending(): int {
    $storage = $this->entityTypeManager->getStorage('webform_handoff');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('alert_status', Handoff::ALERT_PENDING)
      ->sort('created')
      ->range(0, self::BATCH_SIZE)
      ->execute();
    $sent = 0;
    foreach ($storage->loadMultiple($ids) as $record) {
      if ($record instanceof Handoff && $this->send($record)) {
        $sent++;
      }
    }
    return $sent;
  }

  /**
   * Returns the alert recipients, separated by commas.
   */
  private function getRecipients(): string {
    $value = $this->state->get(self::STATE_RECIPIENTS, '');
    return is_string($value) ? trim($value) : '';
  }

}
