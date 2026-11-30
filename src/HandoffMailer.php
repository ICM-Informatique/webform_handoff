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
    $result = $this->mailManager->mail($message->module, $message->key, $message->to, $message->langcode, $params, $message->reply);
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
