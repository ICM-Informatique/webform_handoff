<?php

declare(strict_types=1);

namespace Drupal\webform_handoff;

use Drupal\Core\Mail\MailManagerInterface;

/**
 * Dispatches the emails held by Webform Handoff and returns the real result.
 */
final class HandoffMailer {

  /**
   * The parameter that marks an email dispatched by this module.
   *
   * The mail alter hook lets marked emails through instead of holding them
   * again.
   */
  public const DISPATCH_MARKER = 'webform_handoff_dispatch';

  /**
   * Constructs a HandoffMailer.
   *
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   */
  public function __construct(
    private readonly MailManagerInterface $mailManager,
  ) {}

  /**
   * Dispatches a held email with the arguments of the original call.
   *
   * @param \Drupal\webform_handoff\HeldMessage $message
   *   The held email.
   *
   * @return bool
   *   TRUE when the mail backend reported that the email was sent.
   */
  public function dispatch(HeldMessage $message): bool {
    $params = $message->params;
    $params[self::DISPATCH_MARKER] = TRUE;
    // The visitor is informed by the failure screen of the module.
    $params['_error_message'] = FALSE;
    $result = $this->mailManager->mail($message->module, $message->key, $message->to, $message->langcode, $params, $message->reply);
    return ($result['result'] ?? NULL) === TRUE;
  }

  /**
   * Sends the failure email to the visitor, instead of the acknowledgement.
   *
   * @param \Drupal\webform_handoff\HeldMessage $acknowledgement
   *   The held acknowledgement, which gives the address and the language.
   * @param string $reference
   *   The reference of the submission.
   *
   * @return bool
   *   TRUE when the mail backend reported that the email was sent.
   */
  public function sendVisitorFailure(HeldMessage $acknowledgement, string $reference): bool {
    $result = $this->mailManager->mail('webform_handoff', 'visitor_failure', $acknowledgement->to, $acknowledgement->langcode, [
      'reference' => $reference,
      '_error_message' => FALSE,
    ]);
    return ($result['result'] ?? NULL) === TRUE;
  }

  /**
   * Sends the alert about a failed handoff to the site owner.
   *
   * @param string $to
   *   The alert recipients.
   * @param string $langcode
   *   The language code.
   * @param array{reference: string, webform: string, date: string, nature: string} $params
   *   The alert parameters, without personal data.
   *
   * @return bool
   *   TRUE when the mail backend reported that the email was sent.
   */
  public function sendAlert(string $to, string $langcode, array $params): bool {
    $result = $this->mailManager->mail('webform_handoff', 'alert', $to, $langcode, $params + ['_error_message' => FALSE]);
    return ($result['result'] ?? NULL) === TRUE;
  }

  /**
   * Tells whether a message was dispatched by this module.
   *
   * @param array<mixed> $message
   *   A message passed to hook_mail_alter().
   */
  public static function isDispatched(array $message): bool {
    $params = $message['params'] ?? NULL;
    return is_array($params) && ($params[self::DISPATCH_MARKER] ?? FALSE) === TRUE;
  }

}
