<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Keeps the handoff state of the submissions of the current request.
 *
 * With results disabled, a submission is never stored and has no ID, so the
 * state is kept in memory, keyed by the submission UUID, and disappears at
 * the end of the request. Nothing is written to the database here.
 */
final class HandoffContext {

  /**
   * The states of the tracked submissions, keyed by submission UUID.
   *
   * @var array<string, \Drupal\webform_handoff\SubmissionState>
   */
  private array $states = [];

  /**
   * The UUID of the submission being saved, if any.
   */
  private ?string $active = NULL;

  /**
   * Constructs a HandoffContext.
   *
   * @param \Drupal\webform_handoff\ReferenceGenerator $referenceGenerator
   *   The reference generator.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly ReferenceGenerator $referenceGenerator,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * The maximum number of attempts to generate an unused reference.
   */
  private const MAX_ATTEMPTS = 10;

  /**
   * Starts tracking a submission and returns its reference.
   *
   * Calling it again for the same submission returns the same reference.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   * @param string $recipientHandler
   *   The ID of the email handler that sends to the recipient.
   * @param string $acknowledgementHandler
   *   The ID of the email handler that sends the acknowledgement, or an
   *   empty string.
   *
   * @return string
   *   The reference of the submission.
   */
  public function start(WebformSubmissionInterface $submission, string $recipientHandler = '', string $acknowledgementHandler = ''): string {
    $uuid = $this->key($submission);
    if (!isset($this->states[$uuid])) {
      $this->states[$uuid] = new SubmissionState(
        $submission,
        $this->generateUnusedReference(),
        (string) $submission->getWebform()->id(),
        $recipientHandler,
        $acknowledgementHandler,
      );
    }
    $this->active = $uuid;
    return $this->states[$uuid]->reference;
  }

  /**
   * Returns the reference of a tracked submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   *
   * @return string|null
   *   The reference, or NULL when the submission is not tracked.
   */
  public function getReference(WebformSubmissionInterface $submission): ?string {
    return $this->getState($submission)?->reference;
  }

  /**
   * Returns the state of a tracked submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   *
   * @return \Drupal\webform_handoff\SubmissionState|null
   *   The state, or NULL when the submission is not tracked.
   */
  public function getState(WebformSubmissionInterface $submission): ?SubmissionState {
    return $this->states[$this->key($submission)] ?? NULL;
  }

  /**
   * Holds an email of a tracked submission instead of sending it.
   *
   * The submission is identified by the submission object that Webform
   * passes in the email parameters when available, otherwise by the
   * submission being saved. Webform removes the objects from the parameters
   * in tests.
   *
   * @param \Drupal\webform_handoff\HeldMessage $message
   *   The email prepared by Webform.
   *
   * @return bool
   *   TRUE when the email belongs to a designated email handler of a tracked
   *   submission and was held; its first send must then be cancelled.
   */
  public function hold(HeldMessage $message): bool {
    if ($message->module !== 'webform') {
      return FALSE;
    }
    $submission = $message->params['webform_submission'] ?? NULL;
    $uuid = $submission instanceof WebformSubmissionInterface ? $submission->uuid() : $this->active;
    if (!is_string($uuid) || !isset($this->states[$uuid])) {
      return FALSE;
    }
    $state = $this->states[$uuid];
    $role = $state->roleForKey($message->key);
    if ($state->finished || $role === NULL || isset($state->held[$role])) {
      return FALSE;
    }
    $state->held[$role] = $message;
    return TRUE;
  }

  /**
   * Returns the states whose processing has not finished yet.
   *
   * @return list<\Drupal\webform_handoff\SubmissionState>
   *   The unfinished states.
   */
  public function getUnfinishedStates(): array {
    return array_values(array_filter($this->states, static fn (SubmissionState $state): bool => !$state->finished));
  }

  /**
   * Marks the end of processing of a submission.
   *
   * Held emails are forgotten: they must have been dispatched before.
   *
   * @param \Drupal\webform_handoff\SubmissionState $state
   *   The state of the submission.
   */
  public function finish(SubmissionState $state): void {
    $state->finished = TRUE;
    $state->held = [];
    if ($this->active !== NULL && ($this->states[$this->active] ?? NULL) === $state) {
      $this->active = NULL;
    }
  }

  /**
   * Returns the key of a submission in the state array.
   */
  private function key(WebformSubmissionInterface $submission): string {
    $uuid = $submission->uuid();
    if (!is_string($uuid) || $uuid === '') {
      throw new \LogicException('A submission without UUID cannot be tracked.');
    }
    return $uuid;
  }

  /**
   * Generates a reference that is not used by a record or in this request.
   */
  private function generateUnusedReference(): string {
    $storage = $this->entityTypeManager->getStorage('webform_handoff');
    $used = array_map(static fn (SubmissionState $state): string => $state->reference, $this->states);
    for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
      $reference = $this->referenceGenerator->generate($this->prefix());
      if (in_array($reference, $used, TRUE)) {
        continue;
      }
      $count = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('reference', $reference)
        ->count()
        ->execute();
      if ($count === 0) {
        return $reference;
      }
    }
    throw new \RuntimeException('No unused handoff reference could be generated.');
  }

  /**
   * Returns the configured reference prefix.
   */
  private function prefix(): string {
    $prefix = $this->configFactory->get('webform_handoff.settings')->get('reference_prefix');
    return is_string($prefix) ? $prefix : '';
  }

}
