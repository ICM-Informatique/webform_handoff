<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_handoff\Entity\Handoff;
use Drupal\webform_handoff\Hook\HandoffHooks;
use Psr\Log\LoggerInterface;

/**
 * Builds the failure screen shown to the visitor in the confirmation.
 *
 * The screen is shown in the request that processed the submission, from the
 * state kept in memory: nothing about the visitor is stored to display it.
 */
final class FailureNotice {

  /**
   * Constructs a FailureNotice.
   *
   * @param \Drupal\webform_handoff\HandoffContext $context
   *   The handoff context.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly HandoffContext $context,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Builds the failure screen of a submission whose recipient email failed.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   *
   * @return array<string, mixed>|null
   *   A render array, or NULL when the recipient email was sent or the
   *   submission was not processed in this request.
   */
  public function build(WebformSubmissionInterface $submission): ?array {
    $state = $this->context->getState($submission);
    if ($state === NULL || !$state->finished) {
      return NULL;
    }
    if (($state->statuses[SubmissionState::ROLE_RECIPIENT] ?? NULL) === SubmissionState::STATUS_SENT) {
      return NULL;
    }
    $this->markShown($state->reference);

    $config = $this->configFactory->get('webform_handoff.settings');
    $title = $config->get('failure_screen_title');
    $message = $config->get('failure_screen_message');
    $contact = $this->state->get(HandoffHooks::STATE_CONTACT, '');
    return [
      '#theme' => 'webform_handoff_failure',
      '#title' => is_string($title) ? $title : '',
      '#reference' => $state->reference,
      '#message' => is_string($message) ? $message : '',
      '#contact' => is_string($contact) ? $contact : '',
      '#attached' => ['library' => ['webform_handoff/failure']],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Records that the failure screen was shown to the visitor.
   */
  private function markShown(string $reference): void {
    try {
      $records = $this->entityTypeManager->getStorage('webform_handoff')->loadByProperties(['reference' => $reference]);
      $record = reset($records);
      if ($record instanceof Handoff && !in_array($record->get('visitor_notice_shown')->value, [TRUE, 1, '1'], TRUE)) {
        $record->set('visitor_notice_shown', TRUE);
        $record->save();
      }
    }
    catch (\Throwable) {
      $this->logger->error('The display of the failure screen of the submission @reference could not be recorded.', ['@reference' => $reference]);
    }
  }

}
