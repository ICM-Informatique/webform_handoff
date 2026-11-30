<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\DestructableInterface;
use Drupal\webform\WebformSubmissionInterface;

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
   */
  public function __construct(
    private readonly HandoffContext $context,
    private readonly HandoffMailer $mailer,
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

    $this->context->finish($state);
  }

}
