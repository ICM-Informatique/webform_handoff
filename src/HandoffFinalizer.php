<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\DestructableInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_handoff\Entity\Handoff;
use Psr\Log\LoggerInterface;

/**
 * Runs the end of processing of a tracked submission.
 *
 * The end of processing must run after the postSave() method of every
 * handler, whatever their weights, since the email handlers send their
 * emails there. It runs:
 * - in the confirmForm() method of the handler, which Webform calls after the
 *   submission has been saved, for submissions made through the form;
 * - at the end of the request otherwise, for example for submissions saved
 *   programmatically or when an error interrupted the processing. This is
 *   also the safety net: an email that was held is always dispatched, so the
 *   module can never lose an email that Webform would have sent.
 */
final class HandoffFinalizer implements DestructableInterface {

  /**
   * Constructs a HandoffFinalizer.
   *
   * @param \Drupal\webform_handoff\HandoffContext $context
   *   The handoff context.
   * @param \Drupal\webform_handoff\HandoffMailer $mailer
   *   The mailer.
   * @param \Drupal\webform_handoff\UploadedFileCleaner $fileCleaner
   *   The uploaded file cleaner.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly HandoffContext $context,
    private readonly HandoffMailer $mailer,
    private readonly UploadedFileCleaner $fileCleaner,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Dispatches the held emails and records their delivery statuses.
   *
   * The recipient email is dispatched first. The acknowledgement is
   * dispatched only when the recipient email was sent.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   */
  public function finalize(WebformSubmissionInterface $submission): void {
    $state = $this->context->getState($submission);
    if ($state !== NULL) {
      $this->finalizeState($state);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function destruct(): void {
    foreach ($this->context->getUnfinishedStates() as $state) {
      $this->finalizeState($state);
    }
  }

  /**
   * Dispatches the held emails of a submission and records their statuses.
   *
   * @param \Drupal\webform_handoff\SubmissionState $state
   *   The state of the submission.
   */
  private function finalizeState(SubmissionState $state): void {
    if ($state->finished) {
      return;
    }

    $recipient = $state->held[SubmissionState::ROLE_RECIPIENT] ?? NULL;
    if ($recipient === NULL) {
      $recipient_status = SubmissionState::STATUS_NOT_SENT;
    }
    else {
      $recipient_status = $this->mailer->dispatch($recipient) ? SubmissionState::STATUS_SENT : SubmissionState::STATUS_FAILED;
    }
    $state->statuses[SubmissionState::ROLE_RECIPIENT] = $recipient_status;

    $acknowledgement = $state->held[SubmissionState::ROLE_ACKNOWLEDGEMENT] ?? NULL;
    if ($state->acknowledgementHandler === '') {
      $acknowledgement_status = SubmissionState::STATUS_NOT_CONFIGURED;
    }
    elseif ($acknowledgement === NULL) {
      $acknowledgement_status = SubmissionState::STATUS_NOT_SENT;
    }
    elseif ($recipient_status !== SubmissionState::STATUS_SENT) {
      $acknowledgement_status = SubmissionState::STATUS_CANCELLED;
    }
    else {
      $acknowledgement_status = $this->mailer->dispatch($acknowledgement) ? SubmissionState::STATUS_SENT : SubmissionState::STATUS_FAILED;
    }
    $state->statuses[SubmissionState::ROLE_ACKNOWLEDGEMENT] = $acknowledgement_status;

    // The held emails have been dispatched: the files are no longer needed.
    $files = $this->fileCleaner->deleteUploadedFiles($state->submission, $state->reference);

    $this->context->finish($state);

    try {
      $record = $this->entityTypeManager->getStorage('webform_handoff')->create([
        'reference' => $state->reference,
        'webform' => $state->webformId,
        'recipient_status' => $recipient_status,
        'acknowledgement_status' => $acknowledgement_status,
        'alert_status' => Handoff::ALERT_NOT_APPLICABLE,
      ]);
      if ($record instanceof Handoff) {
        $record->setFileOutcomes($files);
      }
      $record->save();
    }
    catch (\Throwable) {
      $this->logger->error('The handoff record of the submission @reference could not be saved.', ['@reference' => $state->reference]);
    }
    if ($recipient_status !== SubmissionState::STATUS_SENT) {
      $this->logger->error('The recipient email of the submission @reference was not sent.', ['@reference' => $state->reference]);
    }
  }

}
