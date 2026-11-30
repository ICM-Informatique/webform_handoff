<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Config\ConfigFactoryInterface;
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
   * The references, keyed by submission UUID.
   *
   * @var array<string, string>
   */
  private array $references = [];

  /**
   * Constructs a HandoffContext.
   *
   * @param \Drupal\webform_handoff\ReferenceGenerator $referenceGenerator
   *   The reference generator.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   */
  public function __construct(
    private readonly ReferenceGenerator $referenceGenerator,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Starts tracking a submission and returns its reference.
   *
   * Calling it again for the same submission returns the same reference.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   *
   * @return string
   *   The reference of the submission.
   */
  public function start(WebformSubmissionInterface $submission): string {
    $key = $this->key($submission);
    if (!isset($this->references[$key])) {
      $this->references[$key] = $this->referenceGenerator->generate($this->prefix());
    }
    return $this->references[$key];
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
    return $this->references[$this->key($submission)] ?? NULL;
  }

  /**
   * Returns the key of a submission in the state arrays.
   */
  private function key(WebformSubmissionInterface $submission): string {
    $uuid = $submission->uuid();
    if (!is_string($uuid) || $uuid === '') {
      throw new \LogicException('A submission without UUID cannot be tracked.');
    }
    return $uuid;
  }

  /**
   * Returns the configured reference prefix.
   */
  private function prefix(): string {
    $prefix = $this->configFactory->get('webform_handoff.settings')->get('reference_prefix');
    return is_string($prefix) ? $prefix : '';
  }

}
