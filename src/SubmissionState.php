<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\webform\WebformSubmissionInterface;

/**
 * The in-memory handoff state of one submission during the current request.
 */
final class SubmissionState {

  /**
   * The role of the email handler that sends to the recipient.
   */
  public const ROLE_RECIPIENT = 'recipient';

  /**
   * The role of the email handler that sends the acknowledgement.
   */
  public const ROLE_ACKNOWLEDGEMENT = 'acknowledgement';

  /**
   * The email was sent.
   */
  public const STATUS_SENT = 'sent';

  /**
   * The mail backend reported a failure.
   */
  public const STATUS_FAILED = 'failed';

  /**
   * The email handler did not send the email.
   *
   * For example because of its conditions.
   */
  public const STATUS_NOT_SENT = 'not_sent';

  /**
   * The acknowledgement was not sent because the recipient email failed.
   */
  public const STATUS_CANCELLED = 'cancelled';

  /**
   * No email handler is configured for this role.
   */
  public const STATUS_NOT_CONFIGURED = 'not_configured';

  /**
   * The emails held for dispatch, keyed by role.
   *
   * @var array<string, \Drupal\webform_handoff\HeldMessage>
   */
  public array $held = [];

  /**
   * The delivery statuses, keyed by role.
   *
   * @var array<string, string>
   */
  public array $statuses = [];

  /**
   * Whether the end of processing has run.
   */
  public bool $finished = FALSE;

  /**
   * Constructs a SubmissionState.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   * @param string $reference
   *   The reference of the submission.
   * @param string $webformId
   *   The webform ID.
   * @param string $recipientHandler
   *   The ID of the email handler that sends to the recipient.
   * @param string $acknowledgementHandler
   *   The ID of the email handler that sends the acknowledgement, or an
   *   empty string.
   */
  public function __construct(
    public readonly WebformSubmissionInterface $submission,
    public readonly string $reference,
    public readonly string $webformId,
    public readonly string $recipientHandler,
    public readonly string $acknowledgementHandler,
  ) {}

  /**
   * Returns the role of the email handler that uses a mail key.
   *
   * Webform sends its emails with the key "<webform ID>_<handler ID>". The
   * key is compared as a whole with the keys of the configured handlers, never
   * split, since both IDs may contain underscores.
   *
   * @param string $key
   *   The mail key.
   *
   * @return string|null
   *   The role, or NULL when the key belongs to another email handler.
   */
  public function roleForKey(string $key): ?string {
    if ($this->recipientHandler !== '' && $key === $this->webformId . '_' . $this->recipientHandler) {
      return self::ROLE_RECIPIENT;
    }
    if ($this->acknowledgementHandler !== '' && $key === $this->webformId . '_' . $this->acknowledgementHandler) {
      return self::ROLE_ACKNOWLEDGEMENT;
    }
    return NULL;
  }

}
